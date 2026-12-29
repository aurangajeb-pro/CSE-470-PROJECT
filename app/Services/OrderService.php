<?php

namespace App\Services;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentTerms;
use App\Enums\QuotationStatus;
use App\Enums\RecordStatus;
use App\Enums\ReturnRequestStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Enums\ShipmentStatus;
use App\Exceptions\DomainException;
use App\Models\Batch;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\ShipmentShortageSettlement;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly FinanceService $financeService,
        private readonly QuotationService $quotationService,
        private readonly NotificationService $notificationService,
    ) {
    }

    public function createFromQuotation(int $quotationId, int $buyerId): Order
    {
        $result = DB::transaction(function () use ($quotationId, $buyerId) {
            /** @var User $buyer */
            $buyer = User::query()->findOrFail($buyerId);
            if ($buyer->isSuspended() || ! $buyer->hasRole(RoleName::BulkBuyer)) {
                throw new DomainException('Only active bulk buyers may complete B2B quotation checkout.');
            }

            [$rfq, $quotation] = $this->quotationService->lockQuotation($quotationId);

            if ($rfq->buyer_id !== $buyerId) {
                throw new DomainException('You can only confirm your own accepted quotation.');
            }

            $existingOrder = Order::query()->where('quotation_id', $quotation->id)->first();
            if ($existingOrder !== null) {
                return $existingOrder;
            }

            if ($rfq->status !== RfqStatus::Open) {
                throw new DomainException('This RFQ is no longer open for checkout.');
            }
            if ($this->quotationService->expireLockedOffer($rfq, $quotation)) {
                return new DomainException('This RFQ or quotation has expired and cannot be converted into an order.');
            }

            if ($quotation->status !== QuotationStatus::Accepted) {
                throw new DomainException('Only an accepted quotation can be checked out.');
            }
            [$batch, $listing] = $this->inventoryService->lockListingStock($rfq->listing_id);
            /** @var User $supplier */
            $supplier = User::query()->findOrFail($rfq->supplier_id);

            if ($listing->channel !== Channel::B2b || $listing->status !== RecordStatus::Active || $batch->status !== RecordStatus::Active || $supplier->isSuspended()) {
                throw new DomainException('This wholesale listing is no longer available for purchase.');
            }

            $quantity = Decimal::qty($quotation->quantity);
            $unitPrice = Decimal::money($quotation->unit_price_bdt);
            $deliveryCharge = Decimal::money($quotation->delivery_charge_bdt);
            $subtotal = Decimal::mul($quantity, $unitPrice, Decimal::MONEY_SCALE);
            if (! Decimal::isPositive($subtotal, Decimal::MONEY_SCALE)) {
                throw new DomainException('The order subtotal must be at least BDT 0.01.');
            }
            $total = Decimal::add($subtotal, $deliveryCharge, Decimal::MONEY_SCALE);
            $advanceAmount = Decimal::money($quotation->advance_amount_bdt);
            $now = now();
            $advanceDueAt = $quotation->payment_terms === PaymentTerms::OnDelivery
                ? null
                : $now->copy()->addHours((int) config('jhutledger.advance_deadline_hours', 48));

            $order = Order::query()->create([
                'buyer_id' => $buyer->id,
                'supplier_id' => $supplier->id,
                'channel' => Channel::B2b,
                'quotation_id' => $quotation->id,
                'status' => OrderStatus::Confirmed,
                'agreed_shipment_count' => $quotation->planned_shipment_count,
                'subtotal_bdt' => $subtotal,
                'delivery_charge_bdt' => $deliveryCharge,
                'total_bdt' => $total,
                'payment_terms' => $quotation->payment_terms,
                'advance_amount_bdt' => $advanceAmount,
                'advance_due_at' => $advanceDueAt,
                'delivery_address' => $rfq->delivery_address,
                'buyer_snapshot' => $this->partySnapshot($buyer),
                'supplier_snapshot' => $this->partySnapshot($supplier),
            ]);

            $unitCost = Decimal::money($batch->cost_per_kg_bdt);

            $orderItem = OrderItem::query()->create([
                'order_id' => $order->id,
                'listing_id' => $listing->id,
                'batch_id' => $batch->id,
                'material_snapshot' => $this->materialSnapshot($batch, $listing),
                'sale_unit' => SaleUnit::Kg,
                'quantity' => $quantity,
                'kg_per_bundle' => null,
                'quantity_kg' => $quantity,
                'unit_price_bdt' => $unitPrice,
                'unit_cost_bdt' => $unitCost,
                'line_total_bdt' => $subtotal,
            ]);

            $this->inventoryService->reserve($orderItem->id, $buyer->id);

            for ($seq = 1; $seq <= $order->agreed_shipment_count; $seq++) {
                Shipment::query()->create([
                    'order_id' => $order->id,
                    'sequence_no' => $seq,
                    'delivery_charge_bdt' => $seq === 1 ? $deliveryCharge : '0.00',
                    'status' => ShipmentStatus::Pending,
                ]);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => null,
                'new_status' => OrderStatus::Confirmed,
                'changed_by_user_id' => $buyer->id,
                'note' => "Order confirmed from accepted quotation #{$quotation->id} (Rev {$quotation->revision})",
            ]);

            $this->financeService->recordCharge($order->id);
            $this->financeService->issueInvoice($order->id);

            $quotation->update(['status' => QuotationStatus::Converted]);
            $rfq->update(['status' => RfqStatus::Converted]);

            Conversation::query()->where('rfq_id', $rfq->id)->update(['order_id' => $order->id]);

            $this->notificationService->notifyUser(
                $supplier->id,
                "order.created:{$order->id}",
                'order',
                $order->id,
                "New B2B Order #{$order->id} confirmed by {$buyer->name} (Total {$total} BDT).",
                'order.created',
                route('orders.show', $order->id)
            );

            return $order->fresh(['items', 'shipments']);
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function createDirect(int $listingId, int $buyerId, string $quantityInput, string $deliveryAddress, ?string $checkoutKey = null, ?string $expectedPrice = null): Order
    {
        return DB::transaction(function () use ($listingId, $buyerId, $quantityInput, $deliveryAddress, $checkoutKey, $expectedPrice) {
            /** @var User $buyer */
            $buyer = User::query()->lockForUpdate()->findOrFail($buyerId);
            if ($buyer->isSuspended() || ! $buyer->hasRole(RoleName::SmallLotBuyer)) {
                throw new DomainException('Only active small-lot buyer accounts may place direct B2C orders.');
            }

            $quantity = Decimal::qty($quantityInput);
            $address = trim($deliveryAddress);
            if ($checkoutKey !== null) {
                $existing = Order::query()->where('buyer_id', $buyerId)->where('checkout_key', $checkoutKey)->first();
                if ($existing !== null) {
                    $item = $existing->items()->sole();
                    if ($item->listing_id !== $listingId || $item->quantity !== $quantity || $existing->delivery_address !== $address
                        || ($item->sale_unit === SaleUnit::Bundle && ! Decimal::isWholeNumber($quantityInput))) {
                        throw new DomainException('This checkout request was already used with different purchase details.');
                    }

                    return $existing;
                }
            }

            [$batch, $listing] = $this->inventoryService->lockListingStock($listingId);
            /** @var User $supplier */
            $supplier = User::query()->findOrFail($listing->supplier_id);

            if ($listing->status !== RecordStatus::Active || $batch->status !== RecordStatus::Active || $supplier->isSuspended()) {
                throw new DomainException('This listing is no longer active.');
            }
            if ($listing->channel !== Channel::B2c) {
                throw new DomainException('Direct purchase is only available for B2C small-lot listings.');
            }
            if ($listing->supplier_id === $buyer->id) {
                throw new DomainException('You cannot purchase your own listing.');
            }

            if (! Decimal::isPositive($quantity, Decimal::QTY_SCALE)) {
                throw new DomainException('Order quantity must be positive.');
            }
            if (Decimal::comp($quantity, $listing->min_order_quantity, Decimal::QTY_SCALE) < 0) {
                throw new DomainException("Order quantity must be at least {$listing->min_order_quantity}.");
            }

            if ($listing->sale_unit === SaleUnit::Bundle) {
                if (! Decimal::isWholeNumber($quantityInput)) {
                    throw new DomainException('Bundle listings require whole-number bundle quantities.');
                }
                $quantityKg = Decimal::mul($quantity, $listing->kg_per_bundle, Decimal::QTY_SCALE);
                $unitCost = Decimal::mul($batch->cost_per_kg_bdt, $listing->kg_per_bundle, Decimal::MONEY_SCALE);
            } else {
                $quantityKg = $quantity;
                $unitCost = Decimal::money($batch->cost_per_kg_bdt);
            }

            $unitPrice = Decimal::money($listing->unit_price_bdt);
            if ($expectedPrice !== null && Decimal::comp($expectedPrice, $unitPrice, Decimal::MONEY_SCALE) !== 0) {
                throw new DomainException('The listing price changed. Review the updated price before confirming.');
            }
            $subtotal = Decimal::mul($quantity, $unitPrice, Decimal::MONEY_SCALE);
            $deliveryCharge = Decimal::money((string) config('jhutledger.b2c_default_delivery_charge_bdt', '0.00'));
            if (! Decimal::isPositive($subtotal, Decimal::MONEY_SCALE)) {
                throw new DomainException('The order subtotal must be at least BDT 0.01.');
            }
            $total = Decimal::add($subtotal, $deliveryCharge, Decimal::MONEY_SCALE);
            $now = now();
            $advanceDueAt = $now->copy()->addHours((int) config('jhutledger.advance_deadline_hours', 48));

            $order = Order::query()->create([
                'buyer_id' => $buyer->id,
                'supplier_id' => $supplier->id,
                'channel' => Channel::B2c,
                'quotation_id' => null,
                'checkout_key' => $checkoutKey,
                'status' => OrderStatus::Confirmed,
                'agreed_shipment_count' => 1,
                'subtotal_bdt' => $subtotal,
                'delivery_charge_bdt' => $deliveryCharge,
                'total_bdt' => $total,
                'payment_terms' => PaymentTerms::FullAdvance,
                'advance_amount_bdt' => $total,
                'advance_due_at' => $advanceDueAt,
                'delivery_address' => $address,
                'buyer_snapshot' => $this->partySnapshot($buyer),
                'supplier_snapshot' => $this->partySnapshot($supplier),
            ]);

            $orderItem = OrderItem::query()->create([
                'order_id' => $order->id,
                'listing_id' => $listing->id,
                'batch_id' => $batch->id,
                'material_snapshot' => $this->materialSnapshot($batch, $listing),
                'sale_unit' => $listing->sale_unit,
                'quantity' => $quantity,
                'kg_per_bundle' => $listing->kg_per_bundle,
                'quantity_kg' => $quantityKg,
                'unit_price_bdt' => $unitPrice,
                'unit_cost_bdt' => $unitCost,
                'line_total_bdt' => $subtotal,
            ]);

            $this->inventoryService->reserve($orderItem->id, $buyer->id);

            $shipment = Shipment::query()->create([
                'order_id' => $order->id,
                'sequence_no' => 1,
                'delivery_charge_bdt' => $deliveryCharge,
                'status' => ShipmentStatus::Pending,
            ]);

            ShipmentItem::query()->create([
                'shipment_id' => $shipment->id,
                'order_item_id' => $orderItem->id,
                'allocated_quantity' => $quantity,
                'dispatched_quantity' => '0.000',
                'received_quantity' => '0.000',
            ]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => null,
                'new_status' => OrderStatus::Confirmed,
                'changed_by_user_id' => $buyer->id,
                'note' => 'Direct B2C order confirmed at listed price',
            ]);

            $this->financeService->recordCharge($order->id);
            $this->financeService->issueInvoice($order->id);

            $this->notificationService->notifyUser(
                $supplier->id,
                "order.created:{$order->id}",
                'order',
                $order->id,
                "New B2C Order #{$order->id} placed by {$buyer->name} (Total {$total} BDT).",
                'order.created',
                route('orders.show', $order->id)
            );

            return $order->fresh(['items', 'shipments']);
        });
    }

    public function cancel(int $orderId, int $actorId, string $reason = 'Order cancelled before processing'): Order
    {
        return DB::transaction(function () use ($orderId, $actorId, $reason) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            if ($actor->isSuspended()) {
                throw new DomainException('Suspended accounts cannot cancel orders.');
            }

            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->buyer_id !== $actorId && $order->supplier_id !== $actorId && ! $actor->hasRole(RoleName::Admin)) {
                throw new DomainException('Only order participants or administrators may cancel this order.');
            }

            if ($order->status !== OrderStatus::Confirmed) {
                throw new DomainException('Orders can only be cancelled before processing begins.');
            }

            $this->executeCancellationInTransaction($order, $actorId, $reason);

            return $order->fresh();
        });
    }

    public function expireUnpaid(int $orderId): ?Order
    {
        return DB::transaction(function () use ($orderId) {
            /** @var Order|null $order */
            $order = Order::query()->lockForUpdate()->find($orderId);
            if ($order === null) {
                return null;
            }

            return $this->expireUnpaidInCurrentTransaction($order, null);
        });
    }

    public function expireUnpaidInCurrentTransaction(Order $order, ?int $actorId = null): ?Order
    {
        if ($order->status !== OrderStatus::Confirmed || $order->advance_due_at === null) {
            return null;
        }
        if (now()->lessThan($order->advance_due_at)) {
            return null;
        }

        $paidByDeadline = $this->financeService->approvedPaidAmount($order->id, $order->advance_due_at);
        if (Decimal::comp($paidByDeadline, $order->advance_amount_bdt, Decimal::MONEY_SCALE) >= 0) {
            return null;
        }

        $this->executeCancellationInTransaction(
            $order,
            $actorId,
            'Automatically cancelled: required advance payment not received within 48 hours of order confirmation.'
        );

        return $order->fresh();
    }

    public function expireAllDueOrders(): int
    {
        $dueOrderIds = Order::query()
            ->where('status', OrderStatus::Confirmed->value)
            ->whereNotNull('advance_due_at')
            ->where('advance_due_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        $count = 0;
        foreach ($dueOrderIds as $orderId) {
            if ($this->expireUnpaid($orderId) !== null) {
                $count++;
            }
        }

        return $count;
    }

    public function startProcessing(int $orderId, int $actorId, ?string $dispatchEvidence = null): Order
    {
        $result = DB::transaction(function () use ($orderId, $actorId, $dispatchEvidence) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $actor = User::query()->findOrFail($actorId);
            $isSupplier = $actor->isActive() && $actor->hasRole(RoleName::Supplier) && $order->supplier_id === $actorId;
            if (! $isSupplier && ! $this->canRecordSupervisedDispatch($order, $actorId, $dispatchEvidence)) {
                throw new DomainException('Only the order supplier may start processing.');
            }
            if ($order->status !== OrderStatus::Confirmed) {
                throw new DomainException('Only confirmed orders can transition to processing.');
            }

            if ($this->checkAndExpireDeadlineIfNeeded($order)) {
                return ['expired' => true, 'order' => $order->fresh()];
            }

            $approvedPaid = $this->financeService->approvedPaidAmount($order->id);
            if (Decimal::comp($approvedPaid, $order->advance_amount_bdt, Decimal::MONEY_SCALE) < 0) {
                throw new DomainException("Cannot start processing until required advance ({$order->advance_amount_bdt} BDT) is approved. Current approved: {$approvedPaid} BDT.");
            }

            $order->update(['status' => OrderStatus::Processing]);
            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => OrderStatus::Confirmed,
                'new_status' => OrderStatus::Processing,
                'changed_by_user_id' => $actorId,
                'note' => $isSupplier ? 'Supplier started order processing' : 'Administrator recorded verified dispatch for a suspended participant.',
            ]);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "order.status_changed:{$order->id}:processing",
                'order',
                $order->id,
                "Order #{$order->id} is now being processed by the supplier.",
                'order.status_changed',
                route('orders.show', $order->id)
            );

            return ['expired' => false, 'order' => $order->fresh()];
        });

        if ($result['expired']) {
            throw new DomainException('The 48-hour advance payment deadline expired; the order has been automatically cancelled.');
        }

        return $result['order'];
    }

    public function markDispatched(int $orderId, int $actorId): Order
    {
        return DB::transaction(function () use ($orderId, $actorId) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->shipments()->exists()) {
                throw new DomainException('Use the shipment workflow for this order.');
            }
            $actor = User::query()->findOrFail($actorId);
            if (! $actor->isActive() || ! $actor->hasRole(RoleName::Supplier) || $order->supplier_id !== $actorId) {
                throw new DomainException('Only the order supplier may record dispatch.');
            }
            if ($order->status !== OrderStatus::Processing) {
                throw new DomainException('Only processing orders may be dispatched.');
            }

            foreach ($order->items()->orderBy('batch_id')->orderBy('id')->get() as $item) {
                $this->inventoryService->consumeOrderItem($item->id, $actorId);
            }

            return $this->recordTransition($order, OrderStatus::Shipped, $actorId, 'Supplier confirmed dispatch of the full order.');
        });
    }

    public function markDelivered(int $orderId, int $actorId): Order
    {
        return DB::transaction(function () use ($orderId, $actorId) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->shipments()->exists()) {
                throw new DomainException('Use the shipment workflow for this order.');
            }
            $actor = User::query()->findOrFail($actorId);
            if (! $actor->isActive() || ($order->buyer_id !== $actorId && ! $actor->hasRole(RoleName::Admin))) {
                throw new DomainException('Only the buyer or an administrator may confirm full receipt.');
            }
            if ($order->status !== OrderStatus::Shipped) {
                throw new DomainException('Only dispatched orders may be marked delivered.');
            }

            return $this->recordTransition($order, OrderStatus::Delivered, $actorId, 'Full receipt of the order was confirmed.');
        });
    }

    private function recordTransition(Order $order, OrderStatus $status, int $actorId, string $note): Order
    {
        $previous = $order->status;
        $order->update(['status' => $status]);
        $order->statusHistories()->create([
            'previous_status' => $previous,
            'new_status' => $status,
            'changed_by_user_id' => $actorId,
            'note' => $note,
        ]);

        return $order->fresh();
    }

    public function complete(int $orderId, int $actorId): Order
    {
        return DB::transaction(function () use ($orderId, $actorId) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if (! $actor->isActive() || ($order->buyer_id !== $actorId && ! $actor->hasRole(RoleName::Admin))) {
                throw new DomainException('Only the buyer or an administrator may confirm order completion.');
            }
            $ready = $order->shipments()->exists()
                ? in_array($order->status, [OrderStatus::Shipped, OrderStatus::Delivered], true) && $order->allShipmentsAccountedFor()
                : $order->status === OrderStatus::Delivered;
            if (! $ready) {
                throw new DomainException('Every shipment must be received in full or have an approved permanent shortage settlement.');
            }

            $balance = $this->financeService->balance($order->id);
            if (! Decimal::isZero($balance, Decimal::MONEY_SCALE)) {
                throw new DomainException("Order cannot be completed while an outstanding balance remains ({$balance} BDT).");
            }

            $previousStatus = $order->status;
            $order->update([
                'status' => OrderStatus::Completed,
                'completed_at' => now(),
            ]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => $previousStatus,
                'new_status' => OrderStatus::Completed,
                'changed_by_user_id' => $actorId,
                'note' => 'Order completed after delivery was accounted for and the ledger balance reached zero.',
            ]);

            $this->notificationService->notifyUser(
                $order->supplier_id,
                "order.status_changed:{$order->id}:completed",
                'order',
                $order->id,
                "Order #{$order->id} has been marked completed.",
                'order.status_changed',
                route('orders.show', $order->id)
            );

            return $order->fresh();
        });
    }

    public function requestReturn(int $orderId, int $buyerId, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($orderId, $buyerId, $reason) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->buyer_id !== $buyerId || User::query()->findOrFail($buyerId)->isSuspended()) {
                throw new DomainException('Only the order buyer may request a full-order return.');
            }
            $eligible = $order->shipments()->exists()
                ? in_array($order->status, [OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Completed], true)
                    && $order->allShipmentsAccountedFor() && $order->fulfilledItems() !== []
                : in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true) && $order->items()->exists();
            if (! $eligible) {
                throw new DomainException('A return must cover all goods actually received, after every shipment receipt or shortage is resolved.');
            }

            $activeExists = ReturnRequest::query()
                ->where('order_id', $order->id)
                ->whereIn('status', [
                    ReturnRequestStatus::Requested->value,
                    ReturnRequestStatus::Approved->value,
                    ReturnRequestStatus::Received->value,
                ])
                ->exists();

            if ($activeExists) {
                throw new DomainException('An active or received return request already exists for this order.');
            }

            $returnRequest = ReturnRequest::query()->create([
                'order_id' => $order->id,
                'requested_by_user_id' => $buyerId,
                'reason' => trim($reason),
                'status' => ReturnRequestStatus::Requested,
            ]);

            $this->notificationService->notifyUser(
                $order->supplier_id,
                "order.status_changed:return_requested:{$returnRequest->id}",
                'order',
                $order->id,
                "Buyer requested a full-order return for Order #{$order->id}.",
                'order.status_changed',
                route('orders.show', $order->id)
            );

            return $returnRequest;
        });
    }

    public function reviewReturn(int $returnRequestId, int $actorId, bool $approve): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequestId, $actorId, $approve) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            [$order, $returnRequest] = $this->lockReturn($returnRequestId);

            if (! $actor->isActive() || ! $this->canHandleReturn($order, $actor)) {
                throw new DomainException('Only the order supplier or an administrator may review return requests.');
            }
            if ($returnRequest->status !== ReturnRequestStatus::Requested) {
                throw new DomainException('Only requested returns can be reviewed.');
            }

            $newStatus = $approve ? ReturnRequestStatus::Approved : ReturnRequestStatus::Rejected;
            $returnRequest->update([
                'status' => $newStatus,
                'reviewed_by_user_id' => $actorId,
                'reviewed_at' => now(),
            ]);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "order.status_changed:return_reviewed:{$returnRequest->id}:{$newStatus->value}",
                'order',
                $order->id,
                "Your return request for Order #{$order->id} was {$newStatus->value}.",
                'order.status_changed',
                route('orders.show', $order->id)
            );

            return $returnRequest->fresh();
        });
    }

    public function receiveReturn(int $returnRequestId, int $actorId, array $receivedQuantities = []): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequestId, $actorId, $receivedQuantities) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            [$order, $returnRequest] = $this->lockReturn($returnRequestId);

            if ($actor->isSuspended() || ! $this->canHandleReturn($order, $actor)) {
                throw new DomainException('Only the supplier or an administrator may confirm physical receipt of returned goods.');
            }
            if ($returnRequest->status !== ReturnRequestStatus::Approved) {
                throw new DomainException('Return request must be approved before physical receipt can be confirmed.');
            }
            $fulfilled = $order->fulfilledItems();
            if (($order->shipments()->exists() && ! $order->allShipmentsAccountedFor()) || $fulfilled === []) {
                throw new DomainException('Cannot restore material while outbound receipts are unresolved or no goods were received.');
            }

            $hasSettledShortage = $order->shortageAdjustments()['items'] !== [];
            if ($hasSettledShortage && count($receivedQuantities) !== count($fulfilled)) {
                throw new DomainException('Confirm physical return of the entire quantity originally received for each item.');
            }
            $lines = collect($fulfilled)->sortBy([
                fn (array $a, array $b) => $a['item']->batch_id <=> $b['item']->batch_id,
                fn (array $a, array $b) => $a['item']->id <=> $b['item']->id,
            ]);
            foreach ($lines as $itemId => $line) {
                if ($hasSettledShortage && (! isset($receivedQuantities[$itemId])
                    || Decimal::comp($receivedQuantities[$itemId], $line['quantity'], Decimal::QTY_SCALE) !== 0)) {
                    throw new DomainException('Confirm physical return of the entire quantity originally received for each item.');
                }
                $this->inventoryService->restoreReturn($itemId, $returnRequest->id, $actorId, $line['kg']);
            }

            $prevOrderStatus = $order->status;
            $returnRequest->update([
                'status' => ReturnRequestStatus::Received,
                'received_at' => now(),
            ]);

            $order->update(['status' => OrderStatus::Returned]);
            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => $prevOrderStatus,
                'new_status' => OrderStatus::Returned,
                'changed_by_user_id' => $actorId,
                'note' => "All goods previously received by the buyer were physically returned (Return #{$returnRequest->id}).",
            ]);

            $this->financeService->creditAndRequestRefund($order->id, "Full order return received (#{$returnRequest->id})", $returnRequest->id);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "order.status_changed:{$order->id}:returned",
                'order',
                $order->id,
                "Returned goods for Order #{$order->id} were received; full credit posted and any approved payments queued for refund.",
                'order.status_changed',
                route('orders.show', $order->id)
            );

            return $returnRequest->fresh();
        });
    }

    public function repeatListing(Order $order, User $buyer): Listing
    {
        $role = $order->channel === Channel::B2b ? RoleName::BulkBuyer : RoleName::SmallLotBuyer;
        if (! $buyer->isActive() || $order->buyer_id !== $buyer->id || ! $buyer->hasRole($role)) {
            throw new DomainException('Only the eligible buyer may repeat this purchase.');
        }

        $items = $order->items()->with('listing.batch', 'listing.supplier')->limit(2)->get();
        $listing = $items->first()?->listing;
        if ($items->count() !== 1 || $listing === null || $listing->channel !== $order->channel
            || $listing->supplier_id === $buyer->id || ! $listing->isAvailableForTrade()) {
            throw new DomainException('This order cannot be repeated because its listing is no longer available for purchase.');
        }

        return $listing;
    }

    /** @return array{Order, ReturnRequest} */
    private function lockReturn(int $id): array
    {
        $orderId = ReturnRequest::query()->findOrFail($id)->order_id;
        $order = Order::query()->lockForUpdate()->findOrFail($orderId);
        $returnRequest = $order->returnRequests()->lockForUpdate()->findOrFail($id);

        return [$order, $returnRequest];
    }

    private function canHandleReturn(Order $order, User $actor): bool
    {
        return ($actor->id === $order->supplier_id && $actor->hasRole(RoleName::Supplier))
            || $actor->hasRole(RoleName::Admin);
    }

    public function planShipments(int $orderId, int $actorId, array $slotsData, ?string $planReason = null): Order
    {
        $result = DB::transaction(function () use ($orderId, $actorId, $slotsData, $planReason) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $supervised = $order->supplier_id !== $actorId && $this->canRecordSupervisedDispatch($order, $actorId, $planReason);
            if ($order->supplier_id !== $actorId && ! $supervised) {
                throw new DomainException('Only the order supplier may plan shipment slots.');
            }
            if (! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)) {
                throw new DomainException('Shipment planning is only allowed before order dispatch completes.');
            }
            if ($this->expireUnpaidInCurrentTransaction($order) !== null) {
                return new DomainException('The 48-hour advance deadline expired and this order has been cancelled.');
            }

            $shipments = Shipment::query()
                ->where('order_id', $order->id)
                ->orderBy('sequence_no')
                ->lockForUpdate()
                ->get();

            if ($shipments->count() !== $order->agreed_shipment_count || count($slotsData) !== $order->agreed_shipment_count) {
                throw new DomainException("All {$order->agreed_shipment_count} agreed shipment slots must be planned.");
            }

            foreach ($shipments as $shipment) {
                if ($shipment->status !== ShipmentStatus::Pending) {
                    throw new DomainException('Cannot re-plan shipment allocations after any shipment has been dispatched.');
                }
            }

            $orderItems = $order->items()->orderBy('id')->get();
            $totalDeliveryCharges = '0.00';
            $itemAllocatedTotals = [];
            foreach ($orderItems as $item) {
                $itemAllocatedTotals[$item->id] = '0.000';
            }

            foreach ($shipments as $index => $shipment) {
                $slotInput = $slotsData[$shipment->id] ?? $slotsData[$index] ?? null;
                if (! is_array($slotInput)) {
                    throw new DomainException("Missing plan data for shipment #{$shipment->sequence_no}.");
                }

                $charge = Decimal::money($slotInput['delivery_charge_bdt'] ?? '0.00');
                if (Decimal::comp($charge, '0', Decimal::MONEY_SCALE) < 0) {
                    throw new DomainException('Shipment delivery charge cannot be negative.');
                }
                $totalDeliveryCharges = Decimal::add($totalDeliveryCharges, $charge, Decimal::MONEY_SCALE);

                $shipment->update([
                    'transporter_name' => $slotInput['transporter_name'] ?? null,
                    'transporter_contact' => $slotInput['transporter_contact'] ?? null,
                    'vehicle_reference' => $slotInput['vehicle_reference'] ?? null,
                    'tracking_reference' => $slotInput['tracking_reference'] ?? null,
                    'delivery_charge_bdt' => $charge,
                    'estimated_delivery_at' => ! empty($slotInput['estimated_delivery_at'])
                        ? CarbonImmutable::parse($slotInput['estimated_delivery_at'], config('jhutledger.display_timezone', 'Asia/Dhaka'))->setTimezone('UTC')
                        : null,
                ]);

                $allocations = $slotInput['items'] ?? [];
                foreach ($orderItems as $orderItem) {
                    $quantityInput = $allocations[$orderItem->id] ?? '0.000';
                    $qty = Decimal::qty($quantityInput);
                    if (Decimal::comp($qty, '0', Decimal::QTY_SCALE) < 0) {
                        throw new DomainException('Allocated shipment item quantity cannot be negative.');
                    }
                    if ($orderItem->sale_unit === SaleUnit::Bundle && ! Decimal::isWholeNumber($quantityInput)) {
                        throw new DomainException('Bundle shipment allocations must be whole numbers.');
                    }

                    $itemAllocatedTotals[$orderItem->id] = Decimal::add($itemAllocatedTotals[$orderItem->id], $qty, Decimal::QTY_SCALE);

                    ShipmentItem::query()->updateOrCreate(
                        ['shipment_id' => $shipment->id, 'order_item_id' => $orderItem->id],
                        ['allocated_quantity' => $qty]
                    );
                }
            }

            if (Decimal::comp($totalDeliveryCharges, $order->delivery_charge_bdt, Decimal::MONEY_SCALE) !== 0) {
                throw new DomainException("Sum of shipment delivery charges ({$totalDeliveryCharges} BDT) must equal agreed order delivery charge ({$order->delivery_charge_bdt} BDT).");
            }

            foreach ($orderItems as $orderItem) {
                if (Decimal::comp($itemAllocatedTotals[$orderItem->id], $orderItem->quantity, Decimal::QTY_SCALE) !== 0) {
                    throw new DomainException("Total allocated quantity across shipments ({$itemAllocatedTotals[$orderItem->id]}) must equal ordered quantity ({$orderItem->quantity}).");
                }
            }

            if ($supervised) {
                OrderStatusHistory::query()->create([
                    'order_id' => $order->id, 'previous_status' => $order->status, 'new_status' => $order->status,
                    'changed_by_user_id' => $actorId, 'note' => 'Administrator planned shipments for a suspended participant. Reason: '.trim($planReason),
                ]);
            }

            return $order->fresh(['shipments.items']);
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function dispatchShipment(int $shipmentId, int $actorId, array $dispatchData = []): Shipment
    {
        $result = DB::transaction(function () use ($shipmentId, $actorId, $dispatchData) {
            /** @var Shipment $shipmentLookup */
            $shipmentLookup = Shipment::query()->findOrFail($shipmentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($shipmentLookup->order_id);
            /** @var Shipment $shipment */
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);

            $evidence = $dispatchData['dispatch_evidence'] ?? null;
            $supervised = $order->supplier_id !== $actorId && $this->canRecordSupervisedDispatch($order, $actorId, $evidence);
            if ($order->supplier_id !== $actorId && ! $supervised) {
                throw new DomainException('Only the supplier or an administrator with dispatch evidence for a suspended participant may record dispatch.');
            }
            if (! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped], true)) {
                throw new DomainException('Cannot dispatch a shipment in the current order status.');
            }
            if ($shipment->status !== ShipmentStatus::Pending) {
                throw new DomainException('This shipment has already been dispatched or cancelled.');
            }

            if ($this->checkAndExpireDeadlineIfNeeded($order)) {
                return ['expired' => true, 'shipment' => $shipment->fresh()];
            }

            $approvedPaid = $this->financeService->approvedPaidAmount($order->id);
            if (Decimal::comp($approvedPaid, $order->advance_amount_bdt, Decimal::MONEY_SCALE) < 0) {
                throw new DomainException("Dispatch blocked: required approved advance ({$order->advance_amount_bdt} BDT) has not been met.");
            }

            $this->assertShipmentPlanComplete($order);
            if ($order->status === OrderStatus::Confirmed) {
                $order = $this->startProcessing($order->id, $actorId, $supervised ? $evidence : null);
            }

            $shipment->update([
                'transporter_name' => $dispatchData['transporter_name'] ?? $shipment->transporter_name,
                'transporter_contact' => $dispatchData['transporter_contact'] ?? $shipment->transporter_contact,
                'vehicle_reference' => $dispatchData['vehicle_reference'] ?? $shipment->vehicle_reference,
                'tracking_reference' => $dispatchData['tracking_reference'] ?? $shipment->tracking_reference,
                'status' => ShipmentStatus::Dispatched,
                'dispatched_at' => now(),
            ]);

            $shipmentItems = ShipmentItem::query()
                ->where('shipment_id', $shipment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $hasPositiveItem = false;
            foreach ($shipmentItems as $shipmentItem) {
                if (Decimal::isPositive($shipmentItem->allocated_quantity, Decimal::QTY_SCALE)) {
                    $hasPositiveItem = true;
                }
                $shipmentItem->update([
                    'dispatched_quantity' => $shipmentItem->allocated_quantity,
                ]);
                $this->inventoryService->consumeShipmentItem($shipmentItem->id, $actorId);
            }

            if (! $hasPositiveItem) {
                throw new DomainException('Cannot dispatch a shipment slot with zero allocated quantity.');
            }

            $allShipments = Shipment::query()->where('order_id', $order->id)->get();
            $allDispatchedOrBeyond = $allShipments->every(
                fn (Shipment $s) => in_array($s->status, [ShipmentStatus::Dispatched, ShipmentStatus::InTransit, ShipmentStatus::Delivered], true)
            );

            $prevStatus = $order->status;
            $newOrderStatus = $allDispatchedOrBeyond ? OrderStatus::Shipped : OrderStatus::Processing;

            if ($prevStatus !== $newOrderStatus) {
                $order->update(['status' => $newOrderStatus]);
            }
            if ($prevStatus !== $newOrderStatus || $supervised) {
                OrderStatusHistory::query()->create([
                    'order_id' => $order->id,
                    'previous_status' => $prevStatus,
                    'new_status' => $newOrderStatus,
                    'changed_by_user_id' => $actorId,
                    'note' => $supervised
                        ? "Administrator verified physical dispatch for shipment #{$shipment->sequence_no}. Evidence: ".trim($evidence)
                        : "Shipment #{$shipment->sequence_no} dispatched",
                ]);
            }

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "shipment.updated:{$shipment->id}:dispatched",
                'shipment',
                $shipment->id,
                "Shipment #{$shipment->sequence_no} for Order #{$order->id} has been dispatched.",
                'shipment.updated',
                route('orders.show', $order->id)
            );

            return ['expired' => false, 'shipment' => $shipment->fresh('items')];
        });

        if ($result['expired']) {
            throw new DomainException('The 48-hour advance payment deadline expired; the order has been automatically cancelled.');
        }

        return $result['shipment'];
    }

    private function canRecordSupervisedDispatch(Order $order, int $actorId, ?string $evidence): bool
    {
        if (trim((string) $evidence) === '' || ! $order->hasSuspendedParticipant()) {
            return false;
        }

        $actor = User::query()->findOrFail($actorId);

        return $actor->isActive() && $actor->hasRole(RoleName::Admin);
    }

    public function markShipmentInTransit(int $shipmentId, int $actorId): Shipment
    {
        return DB::transaction(function () use ($shipmentId, $actorId) {
            /** @var Shipment $shipmentLookup */
            $shipmentLookup = Shipment::query()->findOrFail($shipmentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($shipmentLookup->order_id);
            /** @var Shipment $shipment */
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);

            if ($order->supplier_id !== $actorId) {
                throw new DomainException('Only the supplier may mark shipment in transit.');
            }
            if ($shipment->status !== ShipmentStatus::Dispatched) {
                throw new DomainException('Only dispatched shipments can transition to in_transit.');
            }
            if ($shipment->shortageSettlement()->exists()) {
                throw new DomainException('A permanently settled shipment cannot change status.');
            }

            $shipment->update(['status' => ShipmentStatus::InTransit]);

            $this->notificationService->notifyUser(
                $order->buyer_id,
                "shipment.updated:{$shipment->id}:in_transit",
                'shipment',
                $shipment->id,
                "Shipment #{$shipment->sequence_no} for Order #{$order->id} is now in transit.",
                'shipment.updated',
                route('orders.show', $order->id)
            );

            return $shipment->fresh();
        });
    }

    public function markShipmentDelivered(
        int $shipmentId,
        int $actorId,
        array $receivedQuantities = [],
        ?string $proofOfDelivery = null,
        ?string $resolutionReason = null
    ): Shipment {
        return DB::transaction(function () use ($shipmentId, $actorId, $receivedQuantities, $proofOfDelivery, $resolutionReason) {
            /** @var Shipment $shipmentLookup */
            $shipmentLookup = Shipment::query()->findOrFail($shipmentId);
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($shipmentLookup->order_id);
            /** @var Shipment $shipment */
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);

            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            $isAdmin = $actor->hasRole(RoleName::Admin);
            if (! $actor->isActive() || ($order->buyer_id !== $actorId && ! $isAdmin)) {
                throw new DomainException('Only the buyer or an active administrator may confirm physical receipt.');
            }
            if ($isAdmin && trim((string) $proofOfDelivery) === '') {
                throw new DomainException('An administrator must provide evidence of physical receipt.');
            }
            if (! in_array($order->status, [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                throw new DomainException('Receipts cannot be changed in the current order state.');
            }
            if ($shipment->shortageSettlement()->exists()) {
                throw new DomainException('The permanent shortage settlement has frozen this receipt.');
            }

            $shipmentItems = ShipmentItem::query()
                ->where('shipment_id', $shipment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $shipment->setRelation('items', $shipmentItems);
            $followUp = $shipment->hasShortReceipt();
            if (! $followUp && ! in_array($shipment->status, [ShipmentStatus::Dispatched, ShipmentStatus::InTransit], true)) {
                throw new DomainException('Only dispatched shipments can have a new receipt recorded.');
            }
            if ($followUp && (! $isAdmin || trim((string) $resolutionReason) === '')) {
                throw new DomainException('An active administrator must record additional received goods and give a reason.');
            }
            if ($shipmentItems->isEmpty() || $shipmentItems->count() !== count($receivedQuantities)) {
                throw new DomainException('Enter the actual quantity received for every shipment item.');
            }

            $incomplete = false;
            $changed = false;
            $details = [];
            foreach ($shipmentItems as $shipmentItem) {
                $actual = $receivedQuantities[$shipmentItem->order_item_id] ?? null;
                if ($actual === null) {
                    throw new DomainException('Enter the actual quantity received for every shipment item.');
                }
                if ($shipmentItem->orderItem->sale_unit === SaleUnit::Bundle && ! Decimal::isWholeNumber($actual)) {
                    throw new DomainException('Bundle receipts must be recorded in whole bundles.');
                }
                $received = Decimal::qty($actual);
                $previous = $shipmentItem->received_quantity;
                if (Decimal::comp($received, $previous, Decimal::QTY_SCALE) < 0
                    || Decimal::comp($received, $shipmentItem->dispatched_quantity, Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('Record a cumulative quantity between the previously received and dispatched quantities.');
                }
                $incomplete = $incomplete || Decimal::comp($received, $shipmentItem->dispatched_quantity, Decimal::QTY_SCALE) < 0;
                $changed = $changed || Decimal::comp($received, $previous, Decimal::QTY_SCALE) > 0;
                $details[] = "item #{$shipmentItem->order_item_id}: {$previous} to {$received} of {$shipmentItem->dispatched_quantity}";
                $shipmentItem->update(['received_quantity' => $received]);
            }
            if ($followUp && ! $changed) {
                throw new DomainException('Record additional physical goods before submitting a shortage resolution.');
            }

            $now = now();
            $shipmentStatus = $incomplete
                ? ($shipment->status === ShipmentStatus::Delivered ? ShipmentStatus::InTransit : $shipment->status)
                : ShipmentStatus::Delivered;

            $shipment->update([
                'status' => $shipmentStatus,
                'receipt_recorded_at' => $now,
                'delivered_at' => $incomplete ? null : $now,
                'proof_of_delivery' => $proofOfDelivery ?? $shipment->proof_of_delivery,
            ]);

            $previousStatus = $order->status;
            if ($order->allShipmentsDeliveredInFull()
                || ($order->undispatchedSettlement !== null && $order->fresh()->derivedDeliveryState() === 'delivered')) {
                $order->update(['status' => OrderStatus::Delivered]);
            } elseif ($previousStatus === OrderStatus::Delivered) {
                $order->update(['status' => OrderStatus::Shipped]);
            }
            $outcome = $incomplete ? 'short receipt recorded' : 'received in full';
            $note = "Shipment #{$shipment->sequence_no} {$outcome}. ".implode('; ', $details).'.';
            if ($proofOfDelivery !== null) {
                $note .= ' Proof: '.$proofOfDelivery;
            }
            if ($followUp) {
                $note .= ' Administrator reason: '.trim($resolutionReason);
            }
            $history = OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => $previousStatus,
                'new_status' => $order->status,
                'changed_by_user_id' => $actorId,
                'note' => $note,
            ]);

            foreach (array_diff([$order->buyer_id, $order->supplier_id], [$actorId]) as $recipient) {
                $this->notificationService->notifyUser(
                    $recipient,
                    "shipment.updated:{$shipment->id}:receipt:{$history->id}",
                    'shipment',
                    $shipment->id,
                    "Shipment #{$shipment->sequence_no} for Order #{$order->id}: {$outcome}.",
                    'shipment.updated',
                    route('orders.show', $order->id)
                );
            }

            return $shipment->fresh('items');
        });
    }

    public function closeUndispatchedRemainder(int $orderId, int $actorId, array $review): void
    {
        DB::transaction(function () use ($orderId, $actorId, $review): void {
            $actor = User::query()->findOrFail($actorId);
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if (! $actor->isActive() || ! $actor->hasRole(RoleName::Admin) || ! $order->hasSuspendedParticipant()) {
                throw new DomainException('An active administrator and a suspended order participant are required.');
            }
            if ($order->status !== OrderStatus::Processing || $order->undispatchedSettlement()->exists()) {
                throw new DomainException('This order has no remainder eligible for closure.');
            }

            $reason = trim($review['reason']);
            if ($reason === '' || trim($review['evidence_path']) === '') {
                throw new DomainException('A reason and supporting evidence are required.');
            }
            $slots = $order->shipments()->with('items')->lockForUpdate()->get();
            $pending = $slots->where('status', ShipmentStatus::Pending);
            $dispatched = $slots->whereIn('status', [ShipmentStatus::Dispatched, ShipmentStatus::InTransit, ShipmentStatus::Delivered]);
            $pendingItems = $pending->pluck('items')->flatten(1);
            $dispatchedItems = $dispatched->pluck('items')->flatten(1);
            if ($pending->isEmpty() || $pending->count() + $dispatched->count() !== $order->agreed_shipment_count
                || ! $dispatchedItems->contains(fn ($item) => Decimal::isPositive($item->dispatched_quantity, Decimal::QTY_SCALE))
                || $pendingItems->contains(fn ($item) => ! Decimal::isZero($item->dispatched_quantity, Decimal::QTY_SCALE))) {
                throw new DomainException('Closure requires both physically dispatched goods and untouched pending shipments.');
            }

            $deliveryCredit = Decimal::money($review['delivery_credit_bdt']);
            if (Decimal::comp($deliveryCredit, 0) < 0 || Decimal::comp($deliveryCredit, $pending->sum('delivery_charge_bdt')) > 0) {
                throw new DomainException('Delivery credit cannot exceed the agreed charges of the cancelled shipments.');
            }

            $prior = $order->shortageAdjustments()['items'];
            $materialCredit = '0.00';
            $items = [];
            foreach ($order->items()->with('reservation')->orderBy('id')->get() as $item) {
                $quantity = '0.000';
                foreach ($pendingItems->where('order_item_id', $item->id) as $allocation) {
                    $quantity = Decimal::add($quantity, $allocation->allocated_quantity, Decimal::QTY_SCALE);
                }
                if (Decimal::isZero($quantity, Decimal::QTY_SCALE)) {
                    continue;
                }
                $kg = $item->kg_per_bundle === null ? $quantity : Decimal::mul($quantity, $item->kg_per_bundle, Decimal::QTY_SCALE);
                if ($item->reservation === null
                    || Decimal::comp($kg, $item->reservation->remaining_kg, Decimal::QTY_SCALE) !== 0) {
                    throw new DomainException('Pending allocations must match the remaining stock reservations.');
                }
                $combined = Decimal::add($quantity, $prior[$item->id]['missing_quantity'] ?? 0, Decimal::QTY_SCALE);
                $credit = Decimal::sub(Decimal::mul($combined, $item->unit_price_bdt), $prior[$item->id]['material_credit_bdt'] ?? 0);
                $items[] = ['order_item_id' => $item->id, 'missing_quantity' => $quantity,
                    'unit_price_bdt' => $item->unit_price_bdt, 'material_credit_bdt' => $credit];
                $materialCredit = Decimal::add($materialCredit, $credit);
                $this->inventoryService->release($item->id, $actorId);
            }
            if ($items === []) {
                throw new DomainException('There is no undispatched material to cancel.');
            }
            $settlement = $order->undispatchedSettlement()->create([
                'administrator_id' => $actorId, 'approved_at' => now(), 'reason' => $reason,
                'evidence_path' => $review['evidence_path'], 'items' => $items, 'shipment_ids' => $pending->modelKeys(),
                'material_credit_bdt' => $materialCredit, 'delivery_credit_bdt' => $deliveryCredit,
            ]);
            $order->shipments()->whereKey($pending->modelKeys())->update(['status' => ShipmentStatus::Cancelled->value]);
            $this->financeService->recordUndispatchedCredit($order, $settlement);
            $order->unsetRelation('shipments');
            $order->update(['status' => $order->derivedDeliveryState() === 'delivered' ? OrderStatus::Delivered : OrderStatus::Shipped]);
            $order->statusHistories()->create([
                'previous_status' => OrderStatus::Processing, 'new_status' => $order->status,
                'changed_by_user_id' => $actorId, 'note' => "Undispatched remainder closed. Reason: {$reason}",
            ]);
        });
    }

    public function settleShipmentShortage(int $shipmentId, int $actorId, array $review): ShipmentShortageSettlement
    {
        return DB::transaction(function () use ($shipmentId, $actorId, $review): ShipmentShortageSettlement {
            $actor = User::query()->findOrFail($actorId);
            if (! $actor->isActive() || ! $actor->hasRole(RoleName::Admin)) {
                throw new DomainException('Only an active administrator may approve a permanent shortage settlement.');
            }

            $orderId = Shipment::query()->findOrFail($shipmentId)->order_id;
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);
            if ($shipment->shortageSettlement()->exists()) {
                throw new DomainException('This shipment shortage has already been permanently settled.');
            }
            if (! in_array($order->status, [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true)
                || ! in_array($shipment->status, [ShipmentStatus::Dispatched, ShipmentStatus::InTransit, ShipmentStatus::Delivered], true)
                || ! $shipment->hasShortReceipt()) {
                throw new DomainException('A recorded short receipt on an active order is required.');
            }

            $reason = trim($review['reason']);
            $deliveryCredit = Decimal::money($review['delivery_credit_bdt']);
            if ($reason === '' || trim($review['evidence_path']) === '') {
                throw new DomainException('An audit reason and supporting evidence are required.');
            }
            if (Decimal::comp($deliveryCredit, 0) < 0 || Decimal::comp($deliveryCredit, $shipment->delivery_charge_bdt) > 0) {
                throw new DomainException('The delivery credit must be between zero and this shipment’s agreed delivery charge.');
            }

            $prior = $order->shortageAdjustments(true)['items'];
            $materialCredit = '0.00';
            $items = [];
            if (count($review['received_quantities']) !== $shipment->items->count()) {
                throw new DomainException('Verify the actual received quantity for every shipment item.');
            }
            foreach ($shipment->items->load('orderItem') as $slotItem) {
                $item = $slotItem->orderItem;
                $reviewedQuantity = $review['received_quantities'][$item->id] ?? null;
                if ($reviewedQuantity === null || Decimal::comp($reviewedQuantity, $slotItem->received_quantity, Decimal::QTY_SCALE) !== 0) {
                    throw new DomainException('The receipt has changed since review. Reload and verify the actual quantities.');
                }
                if (Decimal::comp($slotItem->dispatched_quantity, $slotItem->allocated_quantity, Decimal::QTY_SCALE) !== 0) {
                    throw new DomainException('Resolve the shipment’s dispatch quantities before settling its shortage.');
                }

                $missing = Decimal::sub($slotItem->dispatched_quantity, $slotItem->received_quantity, Decimal::QTY_SCALE);
                $totalMissing = Decimal::add($missing, $prior[$item->id]['missing_quantity'] ?? 0, Decimal::QTY_SCALE);
                $totalCredit = Decimal::mul($totalMissing, $item->unit_price_bdt);
                $credit = Decimal::sub($totalCredit, $prior[$item->id]['material_credit_bdt'] ?? 0);
                $materialCredit = Decimal::add($materialCredit, $credit);
                $items[] = [
                    'shipment_item_id' => $slotItem->id,
                    'order_item_id' => $item->id,
                    'dispatched_quantity' => $slotItem->dispatched_quantity,
                    'received_quantity' => $slotItem->received_quantity,
                    'missing_quantity' => $missing,
                    'unit_price_bdt' => $item->unit_price_bdt,
                    'material_credit_bdt' => $credit,
                ];
            }

            $settlement = $shipment->shortageSettlement()->create([
                'approved_by_user_id' => $actorId, 'approved_at' => now(), 'reason' => $reason,
                'evidence_path' => $review['evidence_path'], 'items' => $items,
                'material_credit_bdt' => $materialCredit, 'delivery_credit_bdt' => $deliveryCredit,
            ]);
            $this->financeService->recordShortageCredit($order, $settlement);

            $legacyReceiptNote = '';
            if ($shipment->status === ShipmentStatus::Delivered) {
                $legacyDeliveredAt = $shipment->delivered_at?->toIso8601String() ?? 'unset';
                $shipment->update([
                    'status' => ShipmentStatus::InTransit,
                    'receipt_recorded_at' => $shipment->receipt_recorded_at ?? $shipment->delivered_at,
                    'delivered_at' => null,
                ]);
                $legacyReceiptNote = " Corrected a legacy full-delivery flag on this short receipt. Its previous delivery timestamp was {$legacyDeliveredAt}.";
            }

            $previousStatus = $order->status;
            if ($previousStatus === OrderStatus::Delivered) {
                $order->update(['status' => OrderStatus::Shipped]);
            }
            OrderStatusHistory::query()->create([
                'order_id' => $order->id, 'previous_status' => $previousStatus, 'new_status' => $order->status,
                'changed_by_user_id' => $actorId,
                'note' => "Permanent shortage settlement #{$settlement->id} approved for shipment #{$shipment->sequence_no}. Material credit BDT {$materialCredit}. Delivery credit BDT {$deliveryCredit}.".$legacyReceiptNote,
            ]);

            foreach (array_unique([$order->buyer_id, $order->supplier_id]) as $recipient) {
                $this->notificationService->notifyUser(
                    $recipient, "shipment.updated:{$shipment->id}:shortage_settled", 'shipment', $shipment->id,
                    "An administrator approved a permanent shortage settlement for Order #{$order->id}.",
                    'shipment.updated', route('shipments.show', $order)
                );
            }

            return $settlement;
        });
    }

    private function assertShipmentPlanComplete(Order $order): void
    {
        $shipments = Shipment::query()->where('order_id', $order->id)->with('items')->get();
        if ($shipments->count() !== $order->agreed_shipment_count) {
            throw new DomainException('Agreed shipment slots are missing or incomplete.');
        }

        $totalCharge = '0.00';
        foreach ($shipments as $shipment) {
            $totalCharge = Decimal::add($totalCharge, $shipment->delivery_charge_bdt, Decimal::MONEY_SCALE);
        }

        if (Decimal::comp($totalCharge, $order->delivery_charge_bdt, Decimal::MONEY_SCALE) !== 0) {
            throw new DomainException('All shipment delivery charges must sum to the agreed order delivery charge before first dispatch.');
        }

        foreach ($order->items as $item) {
            $sumAllocated = '0.000';
            foreach ($shipments as $shipment) {
                foreach ($shipment->items as $si) {
                    if ($si->order_item_id === $item->id) {
                        $sumAllocated = Decimal::add($sumAllocated, $si->allocated_quantity, Decimal::QTY_SCALE);
                    }
                }
            }
            if (Decimal::comp($sumAllocated, $item->quantity, Decimal::QTY_SCALE) !== 0) {
                throw new DomainException('All shipment item allocations must sum to the ordered quantity before first dispatch.');
            }
        }
    }

    private function checkAndExpireDeadlineIfNeeded(Order $order): bool
    {
        if ($order->status === OrderStatus::Confirmed && $order->advance_due_at !== null && now()->greaterThanOrEqualTo($order->advance_due_at)) {
            $paidByDeadline = $this->financeService->approvedPaidAmount($order->id, $order->advance_due_at);
            if (Decimal::comp($paidByDeadline, $order->advance_amount_bdt, Decimal::MONEY_SCALE) < 0) {
                $this->expireUnpaidInCurrentTransaction($order, null);

                return true;
            }
        }

        return false;
    }

    private function executeCancellationInTransaction(Order $order, ?int $actorId, string $reason): void
    {
        foreach ($order->items()->orderBy('id')->get() as $item) {
            $this->inventoryService->release($item->id, $actorId);
        }

        $order->shipments()->where('status', ShipmentStatus::Pending->value)
            ->update(['status' => ShipmentStatus::Cancelled->value]);

        $prev = $order->status;
        $order->update(['status' => OrderStatus::Cancelled]);

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'previous_status' => $prev,
            'new_status' => OrderStatus::Cancelled,
            'changed_by_user_id' => $actorId,
            'note' => $reason,
        ]);

        $this->financeService->creditAndRequestRefund($order->id, $reason);

        $this->notificationService->notifyUser(
            $order->buyer_id,
            "order.status_changed:{$order->id}:cancelled:buyer",
            'order',
            $order->id,
            "Order #{$order->id} was cancelled. {$reason}",
            'order.status_changed',
            route('orders.show', $order->id)
        );
        $this->notificationService->notifyUser(
            $order->supplier_id,
            "order.status_changed:{$order->id}:cancelled:supplier",
            'order',
            $order->id,
            "Order #{$order->id} was cancelled and reserved stock was released. {$reason}",
            'order.status_changed',
            route('orders.show', $order->id)
        );
    }

    private function partySnapshot(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'business_name' => $user->business_name,
            'location' => $user->location,
            'verified' => \App\Models\BusinessVerification::query()->where('user_id', $user->id)
                ->where('status', \App\Enums\BusinessVerificationStatus::Approved->value)->exists(),
        ];
    }

    private function materialSnapshot(Batch $batch, Listing $listing): array
    {
        $latestInspection = $batch->latestQualityInspection;

        return [
            'batch_id' => $batch->id,
            'listing_id' => $listing->id,
            'material_type' => $batch->material_type,
            'composition' => $batch->composition,
            'color' => $batch->color,
            'condition' => $batch->condition,
            'quality_grade' => $latestInspection?->grade,
            'quality_fabric_type' => $latestInspection?->fabric_type,
            'quality_composition' => $latestInspection?->composition,
            'quality_color' => $latestInspection?->color,
            'quality_condition' => $latestInspection?->condition,
            'quality_recorded_at' => $latestInspection?->created_at?->toIso8601String(),
        ];
    }
}

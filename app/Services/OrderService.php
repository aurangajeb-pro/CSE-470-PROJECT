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
use App\Exceptions\DomainException;
use App\Models\Batch;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly FinanceService $financeService,
        private readonly QuotationService $quotationService,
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

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => null,
                'new_status' => OrderStatus::Confirmed,
                'changed_by_user_id' => $buyer->id,
                'note' => "Order confirmed from accepted quotation #{$quotation->id} (Rev {$quotation->revision})",
            ]);

            $this->financeService->recordCharge($order->id);

            $quotation->update(['status' => QuotationStatus::Converted]);
            $rfq->update(['status' => RfqStatus::Converted]);

            return $order->fresh(['items']);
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

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'previous_status' => null,
                'new_status' => OrderStatus::Confirmed,
                'changed_by_user_id' => $buyer->id,
                'note' => 'Direct B2C order confirmed at listed price',
            ]);

            $this->financeService->recordCharge($order->id);

            return $order->fresh(['items']);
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

    public function startProcessing(int $orderId, int $actorId): Order
    {
        $result = DB::transaction(function () use ($orderId, $actorId) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $actor = User::query()->findOrFail($actorId);
            if (! $actor->isActive() || ! $actor->hasRole(RoleName::Supplier) || $order->supplier_id !== $actorId) {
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
                'note' => 'Supplier started order processing',
            ]);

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
            if ($order->status !== OrderStatus::Delivered) {
                throw new DomainException('The buyer must confirm full delivery before completing the order.');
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
                'note' => 'Order completed after full delivery and settlement of the ledger balance.',
            ]);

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
            if (! in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true) || ! $order->items()->exists()) {
                throw new DomainException('A full return may only be requested after the order has been received in full.');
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

            return $returnRequest->fresh();
        });
    }

    public function receiveReturn(int $returnRequestId, int $actorId): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequestId, $actorId) {
            $actor = User::query()->findOrFail($actorId);
            [$order, $returnRequest] = $this->lockReturn($returnRequestId);

            if (! $actor->isActive() || ! $this->canHandleReturn($order, $actor)) {
                throw new DomainException('Only the supplier or an administrator may confirm physical receipt of returned goods.');
            }
            if ($returnRequest->status !== ReturnRequestStatus::Approved
                || ! in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                throw new DomainException('Only an approved return for a received order can be recorded.');
            }

            foreach ($order->items()->orderBy('batch_id')->orderBy('id')->get() as $item) {
                $this->inventoryService->restoreReturn($item->id, $returnRequest->id, $actorId);
            }

            $returnRequest->update(['status' => ReturnRequestStatus::Received, 'received_at' => now()]);
            $this->recordTransition($order, OrderStatus::Returned, $actorId, "Full order physically returned (Return #{$returnRequest->id}).");
            $this->financeService->creditAndRequestRefund($order->id, $returnRequest->id);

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

        $prev = $order->status;
        $order->update(['status' => OrderStatus::Cancelled]);

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'previous_status' => $prev,
            'new_status' => OrderStatus::Cancelled,
            'changed_by_user_id' => $actorId,
            'note' => $reason,
        ]);

        $this->financeService->creditAndRequestRefund($order->id);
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

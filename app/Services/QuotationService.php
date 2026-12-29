<?php

namespace App\Services;

use App\Enums\Channel;
use App\Enums\PaymentTerms;
use App\Enums\QuotationStatus;
use App\Enums\RecordStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\User;
use App\Support\Decimal;
use App\Support\DhakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class QuotationService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly NotificationService $notificationService,
    ) {
    }

    /**
     * F06: Create RFQ, revision 1 pending quotation, and RFQ-linked conversation atomically.
     */
    public function submitRfq(int $listingId, int $actorId, array $terms): array
    {
        $result = DB::transaction(function () use ($listingId, $actorId, $terms) {
            /** @var User $buyer */
            $buyer = User::query()->findOrFail($actorId);
            if ($buyer->isSuspended() || ! $buyer->hasRole(RoleName::BulkBuyer)) {
                throw new DomainException('Only active bulk buyer accounts may submit an RFQ.');
            }

            $listing = $this->lockTradeListing($listingId);
            if ($listing->supplier_id === $buyer->id) {
                throw new DomainException('You cannot submit an RFQ on your own listing.');
            }

            $quantity = Decimal::qty($terms['requested_quantity']);
            $unitPrice = Decimal::money($terms['proposed_unit_price_bdt']);
            $deliveryCharge = Decimal::money($terms['delivery_charge_bdt'] ?? '0.00');
            $shipmentCount = (int) ($terms['planned_shipment_count'] ?? 1);
            $paymentTerms = PaymentTerms::from($terms['payment_terms'] ?? PaymentTerms::FullAdvance->value);
            $expiresAt = DhakaTime::endOfDhakaDayUtc($terms['expires_date']);

            if ($expiresAt->lessThanOrEqualTo(now())) {
                throw new DomainException('RFQ expiry date must be in the future.');
            }

            $availableKg = $listing->availableKg();
            if (Decimal::comp($quantity, $listing->min_order_quantity, Decimal::QTY_SCALE) < 0) {
                throw new DomainException("Requested quantity must meet the minimum order quantity ({$listing->min_order_quantity} kg).");
            }
            if (Decimal::comp($quantity, $availableKg, Decimal::QTY_SCALE) > 0) {
                throw new DomainException("Requested quantity exceeds current listing availability ({$availableKg} kg).");
            }
            if (! Decimal::isPositive($unitPrice, Decimal::MONEY_SCALE)) {
                throw new DomainException('Proposed unit price must be positive.');
            }
            if (Decimal::comp($deliveryCharge, '0', Decimal::MONEY_SCALE) < 0) {
                throw new DomainException('Delivery charge cannot be negative.');
            }
            if ($shipmentCount < 1) {
                throw new DomainException('Planned shipment count must be at least 1.');
            }

            $advanceAmount = $this->resolveAdvanceAmount(
                $paymentTerms,
                $quantity,
                $unitPrice,
                $deliveryCharge,
                $terms['advance_amount_bdt'] ?? null
            );

            $rfq = Rfq::query()->create([
                'listing_id' => $listing->id,
                'buyer_id' => $buyer->id,
                'supplier_id' => $listing->supplier_id,
                'requested_quantity' => $quantity,
                'proposed_unit_price_bdt' => $unitPrice,
                'expires_at' => $expiresAt,
                'status' => RfqStatus::Open,
                'delivery_address' => trim($terms['delivery_address']),
                'note' => $terms['note'] ?? null,
            ]);

            $quotation = Quotation::query()->create([
                'rfq_id' => $rfq->id,
                'offered_by_user_id' => $buyer->id,
                'revision' => 1,
                'quantity' => $quantity,
                'unit_price_bdt' => $unitPrice,
                'delivery_charge_bdt' => $deliveryCharge,
                'delivery_terms' => trim($terms['delivery_terms'] ?? 'Standard B2B delivery to buyer address'),
                'planned_shipment_count' => $shipmentCount,
                'payment_terms' => $paymentTerms,
                'advance_amount_bdt' => $advanceAmount,
                'expires_at' => $expiresAt,
                'status' => QuotationStatus::Pending,
            ]);

            if (isset($terms['conversation_id'])) {
                $conversation = Conversation::query()
                    ->where('buyer_id', $buyer->id)
                    ->where('supplier_id', $listing->supplier_id)
                    ->where('listing_id', $listing->id)
                    ->whereNull('rfq_id')
                    ->whereNull('order_id')
                    ->lockForUpdate()
                    ->find($terms['conversation_id']);
                if ($conversation === null) {
                    throw new DomainException('This conversation cannot be used to open an RFQ.');
                }
                $conversation->update(['rfq_id' => $rfq->id]);
            } else {
                $conversation = Conversation::query()->create([
                    'buyer_id' => $buyer->id,
                    'supplier_id' => $listing->supplier_id,
                    'listing_id' => $listing->id,
                    'rfq_id' => $rfq->id,
                ]);
            }

            $this->notificationService->notifyUser(
                $listing->supplier_id,
                "rfq.created:{$rfq->id}",
                'rfq',
                $rfq->id,
                "New RFQ #{$rfq->id} received from {$buyer->name} for {$quantity} kg.",
                'rfq.created',
                route('rfqs.show', $rfq->id)
            );

            return [
                'rfq' => $rfq,
                'quotation' => $quotation,
                'conversation' => $conversation,
            ];
        });

        return $result;
    }

    /**
     * F07: Submit revised terms and supersede the prior pending offer.
     */
    public function reviseOffer(int $rfqId, int $actorId, array $terms): Quotation
    {
        $result = DB::transaction(function () use ($rfqId, $actorId, $terms) {
            $actor = User::query()->findOrFail($actorId);

            /** @var Rfq $rfq */
            $rfq = Rfq::query()->lockForUpdate()->findOrFail($rfqId);
            if (! $actor->can('revise', $rfq)) {
                throw new DomainException('Only active RFQ participants with the appropriate role may revise an offer.');
            }
            if ($rfq->status !== RfqStatus::Open) {
                throw new DomainException('Cannot revise offers on a closed RFQ.');
            }
            if ($this->expireLockedOffer($rfq)) {
                return new DomainException('This RFQ has expired and can no longer be revised.');
            }

            $accepted = Quotation::query()
                ->where('rfq_id', $rfq->id)
                ->whereNotNull('accepted_at')
                ->lockForUpdate()
                ->first();

            if ($accepted !== null) {
                $this->expireLockedOffer($rfq, $accepted);

                return new DomainException('An offer was accepted for this RFQ. Open a fresh RFQ to renegotiate after cancellation or expiry.');
            }

            $listing = $this->lockTradeListing($rfq->listing_id);

            $quantity = Decimal::qty($terms['quantity']);
            $unitPrice = Decimal::money($terms['unit_price_bdt']);
            $deliveryCharge = Decimal::money($terms['delivery_charge_bdt'] ?? '0.00');
            $shipmentCount = (int) $terms['planned_shipment_count'];
            $paymentTerms = PaymentTerms::from($terms['payment_terms']);
            $expiresAt = isset($terms['expires_date'])
                ? DhakaTime::endOfDhakaDayUtc($terms['expires_date'])
                : CarbonImmutable::instance($rfq->expires_at);

            if ($expiresAt->lessThanOrEqualTo(now())) {
                throw new DomainException('Offer expiry date must be in the future.');
            }
            if ($expiresAt->greaterThan($rfq->expires_at)) {
                throw new DomainException('Offer expiry date cannot exceed the RFQ expiry date.');
            }

            $availableKg = $listing->availableKg();
            if (Decimal::comp($quantity, $listing->min_order_quantity, Decimal::QTY_SCALE) < 0) {
                throw new DomainException("Quantity must be at least the listing minimum ({$listing->min_order_quantity} kg).");
            }
            if (Decimal::comp($quantity, $availableKg, Decimal::QTY_SCALE) > 0) {
                throw new DomainException("Quantity exceeds current available stock ({$availableKg} kg).");
            }
            if (! Decimal::isPositive($unitPrice, Decimal::MONEY_SCALE) || Decimal::comp($deliveryCharge, '0', Decimal::MONEY_SCALE) < 0 || $shipmentCount < 1) {
                throw new DomainException('Invalid price, delivery charge, or planned shipment count.');
            }

            $advanceAmount = $this->resolveAdvanceAmount(
                $paymentTerms,
                $quantity,
                $unitPrice,
                $deliveryCharge,
                $terms['advance_amount_bdt'] ?? null
            );

            Quotation::query()
                ->where('rfq_id', $rfq->id)
                ->where('status', QuotationStatus::Pending->value)
                ->lockForUpdate()
                ->update(['status' => QuotationStatus::Superseded]);

            $maxRev = (int) Quotation::query()->where('rfq_id', $rfq->id)->max('revision');

            $quotation = Quotation::query()->create([
                'rfq_id' => $rfq->id,
                'offered_by_user_id' => $actor->id,
                'revision' => $maxRev + 1,
                'quantity' => $quantity,
                'unit_price_bdt' => $unitPrice,
                'delivery_charge_bdt' => $deliveryCharge,
                'delivery_terms' => trim($terms['delivery_terms']),
                'planned_shipment_count' => $shipmentCount,
                'payment_terms' => $paymentTerms,
                'advance_amount_bdt' => $advanceAmount,
                'expires_at' => $expiresAt,
                'status' => QuotationStatus::Pending,
            ]);

            $this->notificationService->notifyUser(
                $rfq->buyer_id === $actorId ? $rfq->supplier_id : $rfq->buyer_id,
                "quotation.offered:{$quotation->id}",
                'quotation',
                $quotation->id,
                "The other participant submitted revised quotation (Rev {$quotation->revision}) on RFQ #{$rfq->id}.",
                'quotation.offered',
                route('rfqs.show', $rfq->id)
            );

            return $quotation;
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    /**
     * F07: The other participant accepts a pending offer. Freezes terms without creating an order or reserving stock.
     */
    public function acceptOffer(int $quotationId, int $actorId): Quotation
    {
        $result = DB::transaction(function () use ($quotationId, $actorId) {
            [$rfq, $quotation] = $this->lockQuotation($quotationId);
            $this->assertCanRespond($rfq, $quotation, $actorId);
            if ($rfq->status !== RfqStatus::Open) {
                throw new DomainException('RFQ is not open.');
            }
            if ($this->expireLockedOffer($rfq, $quotation)) {
                return new DomainException('This quotation or its RFQ has expired.');
            }
            if ($quotation->status !== QuotationStatus::Pending) {
                throw new DomainException('Only a pending quotation revision can be accepted.');
            }
            $this->lockTradeListing($rfq->listing_id);

            $quotation->update([
                'status' => QuotationStatus::Accepted,
                'accepted_at' => now(),
                'responded_at' => now(),
            ]);

            $this->notificationService->notifyUser(
                $quotation->offered_by_user_id,
                "quotation.accepted:{$quotation->id}",
                'quotation',
                $quotation->id,
                "The other participant accepted your quotation (Rev {$quotation->revision}) for RFQ #{$rfq->id}.",
                'quotation.accepted',
                route('rfqs.show', $rfq->id)
            );

            return $quotation->fresh();
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function rejectOffer(int $quotationId, int $actorId): Quotation
    {
        $result = DB::transaction(function () use ($quotationId, $actorId) {
            [$rfq, $quotation] = $this->lockQuotation($quotationId);
            $this->assertCanRespond($rfq, $quotation, $actorId);
            if ($rfq->status === RfqStatus::Open && $this->expireLockedOffer($rfq, $quotation)) {
                return new DomainException('This quotation or its RFQ has expired.');
            }
            if ($rfq->status !== RfqStatus::Open || $quotation->status !== QuotationStatus::Pending) {
                throw new DomainException('Only a pending quotation on an open RFQ can be rejected.');
            }

            $quotation->update([
                'status' => QuotationStatus::Rejected,
                'responded_at' => now(),
            ]);

            $this->notificationService->notifyUser(
                $quotation->offered_by_user_id,
                "quotation.rejected:{$quotation->id}",
                'quotation',
                $quotation->id,
                "The other participant rejected quotation (Rev {$quotation->revision}) for RFQ #{$rfq->id}.",
                'quotation.rejected',
                route('rfqs.show', $rfq->id)
            );

            return $quotation->fresh();
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function cancelRfq(int $rfqId, int $actorId): Rfq
    {
        $result = DB::transaction(function () use ($rfqId, $actorId) {
            $actor = User::query()->findOrFail($actorId);
            /** @var Rfq $rfq */
            $rfq = Rfq::query()->lockForUpdate()->findOrFail($rfqId);
            if ($actor->isSuspended() || ($rfq->buyer_id !== $actorId && $rfq->supplier_id !== $actorId)) {
                throw new DomainException('Only active RFQ participants may cancel an RFQ.');
            }
            if ($rfq->status !== RfqStatus::Open) {
                throw new DomainException('Only open RFQs can be cancelled.');
            }
            if ($this->expireLockedOffer($rfq)) {
                return new DomainException('This RFQ has already expired.');
            }

            Quotation::query()
                ->where('rfq_id', $rfq->id)
                ->whereIn('status', [QuotationStatus::Pending->value, QuotationStatus::Accepted->value])
                ->lockForUpdate()
                ->update(['status' => QuotationStatus::Cancelled]);

            $rfq->update(['status' => RfqStatus::Cancelled]);

            return $rfq->fresh();
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }

    public function expireDueRfqsAndQuotations(): int
    {
        $expiredCount = 0;

        $dueQuotes = Quotation::query()
            ->whereIn('status', [QuotationStatus::Pending->value, QuotationStatus::Accepted->value])
            ->where('expires_at', '<=', now())
            ->pluck('id');

        foreach ($dueQuotes as $quoteId) {
            DB::transaction(function () use ($quoteId, &$expiredCount): void {
                [$rfq, $q] = $this->lockQuotation($quoteId);
                if ($rfq->status === RfqStatus::Open && $this->expireLockedOffer($rfq, $q)) {
                    $expiredCount++;
                }
            });
        }

        $dueRfqs = Rfq::query()
            ->where('status', RfqStatus::Open->value)
            ->where('expires_at', '<=', now())
            ->pluck('id');

        foreach ($dueRfqs as $rfqId) {
            DB::transaction(function () use ($rfqId, &$expiredCount): void {
                $rfq = Rfq::query()->lockForUpdate()->find($rfqId);
                if ($rfq !== null && $rfq->status === RfqStatus::Open && now()->greaterThanOrEqualTo($rfq->expires_at)) {
                    $this->markRfqExpired($rfq);
                    $expiredCount++;
                }
            });
        }

        return $expiredCount;
    }

    /** @return array{Rfq, Quotation} */
    public function lockQuotation(int $quotationId): array
    {
        $rfqId = Quotation::query()->findOrFail($quotationId)->rfq_id;
        $rfq = Rfq::query()->lockForUpdate()->findOrFail($rfqId);
        $quotation = Quotation::query()->where('rfq_id', $rfqId)->lockForUpdate()->findOrFail($quotationId);

        return [$rfq, $quotation];
    }

    public function expireLockedOffer(Rfq $rfq, ?Quotation $quotation = null): bool
    {
        if (now()->greaterThanOrEqualTo($rfq->expires_at)) {
            $this->markRfqExpired($rfq);

            return true;
        }
        if ($quotation !== null && $quotation->isExpired()
            && in_array($quotation->status, [QuotationStatus::Pending, QuotationStatus::Accepted], true)) {
            $quotation->update(['status' => QuotationStatus::Expired]);

            return true;
        }

        return false;
    }

    private function lockTradeListing(int $listingId): Listing
    {
        [$batch, $listing] = $this->inventoryService->lockListingStock($listingId);
        if ($batch->status !== RecordStatus::Active || $listing->status !== RecordStatus::Active
            || $listing->channel !== Channel::B2b || $listing->supplier->isSuspended()) {
            throw new DomainException('This wholesale listing is no longer available for negotiation.');
        }

        return $listing;
    }

    private function assertCanRespond(Rfq $rfq, Quotation $quotation, int $actorId): void
    {
        $actor = User::query()->findOrFail($actorId);
        if (! $actor->can('respond', [$rfq, $quotation])) {
            throw new DomainException('Only the other active RFQ participant may respond to this offer.');
        }
    }

    private function markRfqExpired(Rfq $rfq): void
    {
        Quotation::query()
            ->where('rfq_id', $rfq->id)
            ->whereIn('status', [QuotationStatus::Pending->value, QuotationStatus::Accepted->value])
            ->lockForUpdate()
            ->update(['status' => QuotationStatus::Expired]);

        $rfq->update(['status' => RfqStatus::Expired]);
    }

    private function resolveAdvanceAmount(
        PaymentTerms $paymentTerms,
        string $quantity,
        string $unitPrice,
        string $deliveryCharge,
        mixed $proposedAdvance
    ): string {
        $subtotal = Decimal::mul($quantity, $unitPrice, Decimal::MONEY_SCALE);
        $total = Decimal::add($subtotal, $deliveryCharge, Decimal::MONEY_SCALE);

        return match ($paymentTerms) {
            PaymentTerms::FullAdvance => $total,
            PaymentTerms::OnDelivery => '0.00',
            PaymentTerms::PartialAdvance => $this->validatePartialAdvance($proposedAdvance, $total),
        };
    }

    private function validatePartialAdvance(mixed $proposedAdvance, string $total): string
    {
        if ($proposedAdvance === null || $proposedAdvance === '') {
            throw new DomainException('Partial advance requires an advance amount.');
        }

        $advance = Decimal::money($proposedAdvance);
        if (! Decimal::isPositive($advance, Decimal::MONEY_SCALE) || Decimal::comp($advance, $total, Decimal::MONEY_SCALE) >= 0) {
            throw new DomainException('Partial advance amount must be greater than 0 and strictly less than the order total.');
        }

        return $advance;
    }
}

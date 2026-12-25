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
use Illuminate\Support\Facades\DB;

class QuotationService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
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

            $conversation = Conversation::query()->create([
                'buyer_id' => $buyer->id,
                'supplier_id' => $listing->supplier_id,
                'listing_id' => $listing->id,
                'rfq_id' => $rfq->id,
            ]);

            return [
                'rfq' => $rfq,
                'quotation' => $quotation,
                'conversation' => $conversation,
            ];
        });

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

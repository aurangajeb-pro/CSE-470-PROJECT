<?php

namespace App\Services;

use App\Enums\Channel;
use App\Enums\RecordStatus;
use App\Enums\ReservationStatus;
use App\Enums\SaleUnit;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Batch;
use App\Models\Listing;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\ShipmentItem;
use App\Models\StockMovement;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    /** @return array{Batch, Listing} */
    public function lockListingStock(int $listingId): array
    {
        $batchId = Listing::query()->findOrFail($listingId)->batch_id;
        $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
        $listing = Listing::query()->lockForUpdate()->findOrFail($listingId);

        return [$batch, $listing];
    }

    public function availableQuantity(int $listingId): array
    {
        $listing = Listing::query()->with('batch')->findOrFail($listingId);
        $availableKg = $listing->availableKg();
        $availableSaleQty = $listing->availableSaleQuantity();

        return [
            'listing_id' => $listing->id,
            'channel' => $listing->channel->value,
            'sale_unit' => $listing->sale_unit->value,
            'kg_per_bundle' => $listing->kg_per_bundle,
            'available_quantity' => $availableSaleQty,
            'available_kg' => $availableKg,
            'status' => $listing->status->value,
        ];
    }

    public function createBatch(int $supplierId, array $data): Batch
    {
        return DB::transaction(function () use ($supplierId, $data) {
            $onHand = Decimal::qty($data['on_hand_kg']);
            $cost = Decimal::money($data['cost_per_kg_bdt']);

            if (Decimal::comp($onHand, '0', Decimal::QTY_SCALE) < 0) {
                throw new DomainException('Initial on-hand quantity cannot be negative.');
            }
            if (Decimal::comp($cost, '0', Decimal::MONEY_SCALE) < 0) {
                throw new DomainException('Cost per kg cannot be negative.');
            }

            $batch = Batch::query()->create([
                'supplier_id' => $supplierId,
                'material_type' => $data['material_type'],
                'composition' => $data['composition'],
                'color' => $data['color'],
                'condition' => $data['condition'],
                'cost_per_kg_bdt' => $cost,
                'on_hand_kg' => $onHand,
                'status' => RecordStatus::Active,
            ]);

            if (Decimal::isPositive($onHand, Decimal::QTY_SCALE)) {
                StockMovement::query()->create([
                    'batch_id' => $batch->id,
                    'actor_id' => $supplierId,
                    'type' => StockMovementType::AdjustIn,
                    'quantity_kg' => $onHand,
                    'operation_key' => "batch_init:{$batch->id}",
                    'reason' => 'Initial batch physical stock recorded',
                ]);
            }

            return $batch;
        });
    }

    public function adjustBatchStock(int $batchId, int $actorId, string $direction, string $quantityKg, string $reason): Batch
    {
        return DB::transaction(function () use ($batchId, $actorId, $direction, $quantityKg, $reason) {
            /** @var Batch $batch */
            $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
            if ($batch->supplier_id !== $actorId) {
                throw new DomainException('Only the batch owner can adjust batch stock.');
            }

            $qty = Decimal::qty($quantityKg);
            if (! Decimal::isPositive($qty, Decimal::QTY_SCALE)) {
                throw new DomainException('Adjustment quantity must be positive.');
            }

            $allocatedSum = $this->lockedBatchAllocatedKg($batch->id);

            if ($direction === StockMovementType::AdjustIn->value) {
                $newOnHand = Decimal::add($batch->on_hand_kg, $qty, Decimal::QTY_SCALE);
                $type = StockMovementType::AdjustIn;
            } elseif ($direction === StockMovementType::AdjustOut->value) {
                $newOnHand = Decimal::sub($batch->on_hand_kg, $qty, Decimal::QTY_SCALE);
                if (Decimal::comp($newOnHand, $allocatedSum, Decimal::QTY_SCALE) < 0) {
                    throw new DomainException('Cannot reduce physical batch stock below total allocated listing quantities.');
                }
                $type = StockMovementType::AdjustOut;
            } else {
                throw new DomainException('Invalid stock adjustment type.');
            }

            $batch->update(['on_hand_kg' => $newOnHand]);

            StockMovement::query()->create([
                'batch_id' => $batch->id,
                'actor_id' => $actorId,
                'type' => $type,
                'quantity_kg' => $qty,
                'operation_key' => 'batch_adjust:'.$batch->id.':'.uniqid('', true),
                'reason' => $reason,
            ]);

            return $batch->fresh();
        });
    }

    public function archiveBatch(int $batchId, int $actorId): Batch
    {
        return DB::transaction(function () use ($batchId, $actorId) {
            /** @var Batch $batch */
            $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
            if ($batch->supplier_id !== $actorId) {
                throw new DomainException('Only the batch owner can archive this batch.');
            }

            $activeListings = Listing::query()
                ->where('batch_id', $batch->id)
                ->where('status', RecordStatus::Active->value)
                ->exists();

            if ($activeListings) {
                throw new DomainException('Archive active listings for this batch before archiving the batch.');
            }

            $batch->update(['status' => RecordStatus::Archived]);

            return $batch->fresh();
        });
    }

    public function createListing(int $batchId, int $supplierId, array $data): Listing
    {
        return DB::transaction(function () use ($batchId, $supplierId, $data) {
            /** @var Batch $batch */
            $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
            if ($batch->supplier_id !== $supplierId) {
                throw new DomainException('You can only create listings from your own batches.');
            }
            if ($batch->status !== RecordStatus::Active) {
                throw new DomainException('Cannot allocate stock from an archived batch.');
            }

            $channel = Channel::from($data['channel']);
            $saleUnit = SaleUnit::from($data['sale_unit']);

            if ($channel === Channel::B2b && $saleUnit !== SaleUnit::Kg) {
                throw new DomainException('B2B wholesale listings must use kg as the sale unit.');
            }

            $kgPerBundle = null;
            if ($saleUnit === SaleUnit::Bundle) {
                $kgPerBundle = Decimal::qty($data['kg_per_bundle'] ?? '0');
                if (! Decimal::isPositive($kgPerBundle, Decimal::QTY_SCALE)) {
                    throw new DomainException('Bundle listings require a positive kg per bundle conversion.');
                }
            }

            $unitPrice = Decimal::money($data['unit_price_bdt']);
            $minOrder = Decimal::qty($data['min_order_quantity']);
            $allocatedKg = Decimal::qty($data['allocated_kg']);

            if (! Decimal::isPositive($unitPrice, Decimal::MONEY_SCALE) || ! Decimal::isPositive($minOrder, Decimal::QTY_SCALE)) {
                throw new DomainException('Unit price and minimum order quantity must be positive.');
            }

            if ($saleUnit === SaleUnit::Bundle && ! Decimal::isWholeNumber($data['min_order_quantity'])) {
                throw new DomainException('Minimum order quantity for bundle listings must be a whole number.');
            }

            if (! Decimal::isPositive($allocatedKg, Decimal::QTY_SCALE)) {
                throw new DomainException('Allocated quantity must be positive.');
            }

            $currentAllocated = $this->lockedBatchAllocatedKg($batch->id);
            $unallocated = Decimal::sub($batch->on_hand_kg, $currentAllocated, Decimal::QTY_SCALE);

            if (Decimal::comp($allocatedKg, $unallocated, Decimal::QTY_SCALE) > 0) {
                throw new DomainException("Requested allocation ({$allocatedKg} kg) exceeds batch unallocated stock ({$unallocated} kg).");
            }

            $listing = Listing::query()->create([
                'batch_id' => $batch->id,
                'supplier_id' => $supplierId,
                'channel' => $channel,
                'sale_unit' => $saleUnit,
                'kg_per_bundle' => $kgPerBundle,
                'unit_price_bdt' => $unitPrice,
                'min_order_quantity' => $minOrder,
                'allocated_kg' => $allocatedKg,
                'reserved_kg' => '0.000',
                'status' => RecordStatus::Active,
            ]);

            StockMovement::query()->create([
                'batch_id' => $batch->id,
                'listing_id' => $listing->id,
                'actor_id' => $supplierId,
                'type' => StockMovementType::Allocate,
                'quantity_kg' => $allocatedKg,
                'operation_key' => "listing_create_allocate:{$listing->id}",
                'reason' => 'Initial allocation to listing',
            ]);

            return $listing;
        });
    }

    public function adjustListingAllocation(int $listingId, int $actorId, string $deltaKg, string $reason): Listing
    {
        return DB::transaction(function () use ($listingId, $actorId, $deltaKg, $reason) {
            [$batch, $listing] = $this->lockListingStock($listingId);

            if ($listing->supplier_id !== $actorId) {
                throw new DomainException('Only the listing supplier can adjust allocations.');
            }
            if ($listing->status !== RecordStatus::Active) {
                throw new DomainException('Cannot allocate to an archived listing.');
            }

            $delta = Decimal::qty($deltaKg);
            if (Decimal::isZero($delta, Decimal::QTY_SCALE)) {
                throw new DomainException('Allocation change cannot be zero.');
            }

            if (Decimal::isPositive($delta, Decimal::QTY_SCALE)) {
                $currentAllocated = $this->lockedBatchAllocatedKg($batch->id);
                $unallocated = Decimal::sub($batch->on_hand_kg, $currentAllocated, Decimal::QTY_SCALE);
                if (Decimal::comp($delta, $unallocated, Decimal::QTY_SCALE) > 0) {
                    throw new DomainException('Allocation increase exceeds unallocated batch stock.');
                }
                $newAllocated = Decimal::add($listing->allocated_kg, $delta, Decimal::QTY_SCALE);
                $type = StockMovementType::Allocate;
                $moveQty = $delta;
            } else {
                $absDelta = ltrim($delta, '-');
                $newAllocated = Decimal::sub($listing->allocated_kg, $absDelta, Decimal::QTY_SCALE);
                if (Decimal::comp($newAllocated, $listing->reserved_kg, Decimal::QTY_SCALE) < 0) {
                    throw new DomainException('Cannot deallocate below currently reserved quantity.');
                }
                $type = StockMovementType::Deallocate;
                $moveQty = $absDelta;
            }

            $listing->update(['allocated_kg' => $newAllocated]);

            StockMovement::query()->create([
                'batch_id' => $batch->id,
                'listing_id' => $listing->id,
                'actor_id' => $actorId,
                'type' => $type,
                'quantity_kg' => $moveQty,
                'operation_key' => 'listing_alloc:'.$listing->id.':'.uniqid('', true),
                'reason' => $reason,
            ]);

            return $listing->fresh();
        });
    }

    public function archiveListing(int $listingId, int $actorId): Listing
    {
        return DB::transaction(function () use ($listingId, $actorId) {
            [$batch, $listing] = $this->lockListingStock($listingId);

            if ($listing->supplier_id !== $actorId) {
                throw new DomainException('Only the listing owner can archive this listing.');
            }
            if ($listing->status === RecordStatus::Archived) {
                return $listing;
            }

            $unreservedKg = Decimal::sub($listing->allocated_kg, $listing->reserved_kg, Decimal::QTY_SCALE);
            $listing->update([
                'allocated_kg' => $listing->reserved_kg,
                'status' => RecordStatus::Archived,
            ]);

            if (Decimal::isPositive($unreservedKg, Decimal::QTY_SCALE)) {
                StockMovement::query()->create([
                    'batch_id' => $batch->id,
                    'listing_id' => $listing->id,
                    'actor_id' => $actorId,
                    'type' => StockMovementType::Deallocate,
                    'quantity_kg' => $unreservedKg,
                    'operation_key' => "listing_archive_deallocate:{$listing->id}",
                    'reason' => 'Released unreserved allocation on listing archive',
                ]);
            }

            return $listing->fresh();
        });
    }

    public function reserve(int $orderItemId, ?int $actorId = null): Reservation
    {
        $orderItem = OrderItem::query()->lockForUpdate()->findOrFail($orderItemId);
        $existing = Reservation::query()->where('order_item_id', $orderItemId)->first();
        if ($existing !== null) {
            return $existing;
        }

        [$batch, $listing] = $this->lockListingStock($orderItem->listing_id);

        if ($listing->status !== RecordStatus::Active || $batch->status !== RecordStatus::Active) {
            throw new DomainException('Listing or batch is no longer active for reservation.');
        }

        $neededKg = Decimal::qty($orderItem->quantity_kg);
        $availableKg = Decimal::sub($listing->allocated_kg, $listing->reserved_kg, Decimal::QTY_SCALE);

        $batchReserved = Listing::query()->where('batch_id', $batch->id)->sum('reserved_kg');
        $batchAvailable = Decimal::sub($batch->on_hand_kg, $batchReserved, Decimal::QTY_SCALE);
        if (Decimal::comp($neededKg, $availableKg, Decimal::QTY_SCALE) > 0
            || Decimal::comp($neededKg, $batchAvailable, Decimal::QTY_SCALE) > 0) {
            throw new DomainException("Insufficient available stock ({$availableKg} kg available, {$neededKg} kg required).");
        }

        $reservation = Reservation::query()->create([
            'order_item_id' => $orderItem->id,
            'listing_id' => $listing->id,
            'quantity_kg' => $neededKg,
            'remaining_kg' => $neededKg,
            'status' => ReservationStatus::Reserved,
        ]);

        $listing->update([
            'reserved_kg' => Decimal::add($listing->reserved_kg, $neededKg, Decimal::QTY_SCALE),
        ]);

        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'listing_id' => $listing->id,
            'order_item_id' => $orderItem->id,
            'actor_id' => $actorId,
            'type' => StockMovementType::Reserve,
            'quantity_kg' => $neededKg,
            'operation_key' => "reserve:order_item:{$orderItem->id}",
            'reason' => 'Stock reserved at order checkout',
        ]);

        return $reservation;
    }

    public function release(int $orderItemId, ?int $actorId = null): ?Reservation
    {
        /** @var Reservation|null $reservation */
        $reservation = Reservation::query()->lockForUpdate()->where('order_item_id', $orderItemId)->first();
        if ($reservation === null || $reservation->status !== ReservationStatus::Reserved) {
            return $reservation;
        }

        $remainingKg = Decimal::qty($reservation->remaining_kg);
        [$batch, $listing] = $this->lockListingStock($reservation->listing_id);

        if (Decimal::isPositive($remainingKg, Decimal::QTY_SCALE)) {
            $newReserved = Decimal::sub($listing->reserved_kg, $remainingKg, Decimal::QTY_SCALE);
            if (Decimal::comp($newReserved, '0', Decimal::QTY_SCALE) < 0) {
                throw new DomainException('Listing reserved stock invariant violated during release.');
            }

            $listingUpdate = ['reserved_kg' => $newReserved];
            $archivedDeallocate = false;

            if ($listing->status === RecordStatus::Archived) {
                $newAllocated = Decimal::sub($listing->allocated_kg, $remainingKg, Decimal::QTY_SCALE);
                if (Decimal::comp($newAllocated, $newReserved, Decimal::QTY_SCALE) < 0) {
                    throw new DomainException('Listing allocated stock invariant violated during archived release.');
                }
                $listingUpdate['allocated_kg'] = $newAllocated;
                $archivedDeallocate = true;
            }

            $listing->update($listingUpdate);

            $opKey = "release:order_item:{$orderItemId}";
            if (! StockMovement::query()->where('operation_key', $opKey)->exists()) {
                StockMovement::query()->create([
                    'batch_id' => $batch->id,
                    'listing_id' => $listing->id,
                    'order_item_id' => $orderItemId,
                    'actor_id' => $actorId,
                    'type' => StockMovementType::Release,
                    'quantity_kg' => $remainingKg,
                    'operation_key' => $opKey,
                    'reason' => 'Released remaining reservation on order cancellation',
                ]);
            }

            if ($archivedDeallocate) {
                $deallocKey = "deallocate_archived:order_item:{$orderItemId}";
                if (! StockMovement::query()->where('operation_key', $deallocKey)->exists()) {
                    StockMovement::query()->create([
                        'batch_id' => $batch->id,
                        'listing_id' => $listing->id,
                        'order_item_id' => $orderItemId,
                        'actor_id' => $actorId,
                        'type' => StockMovementType::Deallocate,
                        'quantity_kg' => $remainingKg,
                        'operation_key' => $deallocKey,
                        'reason' => 'Returned cancelled reservation from archived listing to unallocated batch stock',
                    ]);
                }
            }
        }

        $reservation->update([
            'remaining_kg' => '0.000',
            'status' => ReservationStatus::Released,
        ]);

        return $reservation->fresh();
    }

    public function consumeShipmentItem(int $shipmentItemId, ?int $actorId = null): void
    {
        $opKey = "dispatch:shipment_item:{$shipmentItemId}";
        if (StockMovement::query()->where('operation_key', $opKey)->exists()) {
            return;
        }

        /** @var ShipmentItem $shipmentItem */
        $shipmentItem = ShipmentItem::query()->lockForUpdate()->findOrFail($shipmentItemId);
        /** @var OrderItem $orderItem */
        $orderItem = OrderItem::query()->lockForUpdate()->findOrFail($shipmentItem->order_item_id);
        /** @var Reservation $reservation */
        $reservation = Reservation::query()->lockForUpdate()->where('order_item_id', $orderItem->id)->firstOrFail();
        [$batch, $listing] = $this->lockListingStock($reservation->listing_id);

        if ($reservation->status !== ReservationStatus::Reserved) {
            throw new DomainException('Reservation is not active for dispatch.');
        }

        $dispatchedSaleQty = Decimal::qty($shipmentItem->dispatched_quantity);
        if (! Decimal::isPositive($dispatchedSaleQty, Decimal::QTY_SCALE)) {
            return;
        }

        $dispatchKg = $orderItem->sale_unit === SaleUnit::Bundle
            ? Decimal::mul($dispatchedSaleQty, $orderItem->kg_per_bundle, Decimal::QTY_SCALE)
            : $dispatchedSaleQty;

        if (Decimal::comp($dispatchKg, $reservation->remaining_kg, Decimal::QTY_SCALE) > 0) {
            throw new DomainException('Dispatch quantity exceeds remaining reserved stock.');
        }

        $newRemaining = Decimal::sub($reservation->remaining_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newReserved = Decimal::sub($listing->reserved_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newAllocated = Decimal::sub($listing->allocated_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newOnHand = Decimal::sub($batch->on_hand_kg, $dispatchKg, Decimal::QTY_SCALE);

        if (
            Decimal::comp($newRemaining, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newReserved, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newAllocated, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newOnHand, '0', Decimal::QTY_SCALE) < 0
        ) {
            throw new DomainException('Negative stock prevented during shipment dispatch.');
        }

        $reservation->update([
            'remaining_kg' => $newRemaining,
            'status' => Decimal::isZero($newRemaining, Decimal::QTY_SCALE)
                ? ReservationStatus::Consumed
                : ReservationStatus::Reserved,
        ]);

        $listing->update([
            'reserved_kg' => $newReserved,
            'allocated_kg' => $newAllocated,
        ]);

        $batch->update([
            'on_hand_kg' => $newOnHand,
        ]);

        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'listing_id' => $listing->id,
            'order_item_id' => $orderItem->id,
            'shipment_item_id' => $shipmentItem->id,
            'actor_id' => $actorId,
            'type' => StockMovementType::Dispatch,
            'quantity_kg' => $dispatchKg,
            'operation_key' => $opKey,
            'reason' => "Dispatched shipment item #{$shipmentItem->id}",
        ]);
    }

    public function consumeOrderItem(int $orderItemId, ?int $actorId = null): void
    {
        $opKey = "dispatch:order_item:{$orderItemId}";
        if (StockMovement::query()->where('operation_key', $opKey)->exists()) {
            return;
        }

        /** @var OrderItem $orderItem */
        $orderItem = OrderItem::query()->lockForUpdate()->findOrFail($orderItemId);
        /** @var Reservation $reservation */
        $reservation = Reservation::query()->lockForUpdate()->where('order_item_id', $orderItem->id)->firstOrFail();
        [$batch, $listing] = $this->lockListingStock($reservation->listing_id);

        if ($reservation->status !== ReservationStatus::Reserved) {
            throw new DomainException('Reservation is not active for dispatch.');
        }

        $dispatchKg = $orderItem->quantity_kg;
        if (Decimal::comp($dispatchKg, $reservation->remaining_kg, Decimal::QTY_SCALE) > 0) {
            throw new DomainException('Dispatch quantity exceeds remaining reserved stock.');
        }

        $newRemaining = Decimal::sub($reservation->remaining_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newReserved = Decimal::sub($listing->reserved_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newAllocated = Decimal::sub($listing->allocated_kg, $dispatchKg, Decimal::QTY_SCALE);
        $newOnHand = Decimal::sub($batch->on_hand_kg, $dispatchKg, Decimal::QTY_SCALE);

        if (
            Decimal::comp($newRemaining, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newReserved, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newAllocated, '0', Decimal::QTY_SCALE) < 0 ||
            Decimal::comp($newOnHand, '0', Decimal::QTY_SCALE) < 0
        ) {
            throw new DomainException('Negative stock prevented during shipment dispatch.');
        }

        $reservation->update([
            'remaining_kg' => $newRemaining,
            'status' => Decimal::isZero($newRemaining, Decimal::QTY_SCALE)
                ? ReservationStatus::Consumed
                : ReservationStatus::Reserved,
        ]);

        $listing->update([
            'reserved_kg' => $newReserved,
            'allocated_kg' => $newAllocated,
        ]);

        $batch->update([
            'on_hand_kg' => $newOnHand,
        ]);

        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'listing_id' => $listing->id,
            'order_item_id' => $orderItem->id,
            'actor_id' => $actorId,
            'type' => StockMovementType::Dispatch,
            'quantity_kg' => $dispatchKg,
            'operation_key' => $opKey,
            'reason' => "Dispatched order item #{$orderItemId}",
        ]);
    }

    public function restoreReturn(int $orderItemId, int $returnRequestId, ?int $actorId = null, ?string $receivedKg = null): void
    {
        $opKey = "return:order_item:{$orderItemId}:return:{$returnRequestId}";
        if (StockMovement::query()->where('operation_key', $opKey)->exists()) {
            return;
        }

        /** @var OrderItem $orderItem */
        $orderItem = OrderItem::query()->lockForUpdate()->findOrFail($orderItemId);
        /** @var Batch $batch */
        $batch = Batch::query()->lockForUpdate()->findOrFail($orderItem->batch_id);

        $restoreKg = Decimal::qty($receivedKg ?? $orderItem->quantity_kg);
        if (! Decimal::isPositive($restoreKg, Decimal::QTY_SCALE)
            || Decimal::comp($restoreKg, $orderItem->quantity_kg, Decimal::QTY_SCALE) > 0) {
            throw new DomainException('Returned stock must be positive and cannot exceed the original order quantity.');
        }
        $batch->update([
            'on_hand_kg' => Decimal::add($batch->on_hand_kg, $restoreKg, Decimal::QTY_SCALE),
        ]);

        StockMovement::query()->create([
            'batch_id' => $batch->id,
            'listing_id' => $orderItem->listing_id,
            'order_item_id' => $orderItem->id,
            'return_request_id' => $returnRequestId,
            'actor_id' => $actorId,
            'type' => StockMovementType::Return,
            'quantity_kg' => $restoreKg,
            'operation_key' => $opKey,
            'reason' => "Physical stock restored from received return request #{$returnRequestId}",
        ]);
    }

    private function lockedBatchAllocatedKg(int $batchId): string
    {
        $listings = Listing::query()->where('batch_id', $batchId)->orderBy('id')->lockForUpdate()->get();
        $sum = '0.000';
        foreach ($listings as $listing) {
            $sum = Decimal::add($sum, $listing->allocated_kg, Decimal::QTY_SCALE);
        }

        return $sum;
    }
}

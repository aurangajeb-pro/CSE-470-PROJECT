<?php

namespace App\Services;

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
}

<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentTerms;
use App\Enums\ShipmentStatus;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'buyer_id',
        'supplier_id',
        'channel',
        'quotation_id',
        'checkout_key',
        'status',
        'agreed_shipment_count',
        'subtotal_bdt',
        'delivery_charge_bdt',
        'total_bdt',
        'payment_terms',
        'advance_amount_bdt',
        'advance_due_at',
        'delivery_address',
        'buyer_snapshot',
        'supplier_snapshot',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'status' => OrderStatus::class,
            'agreed_shipment_count' => 'integer',
            'subtotal_bdt' => 'string',
            'delivery_charge_bdt' => 'string',
            'total_bdt' => 'string',
            'payment_terms' => PaymentTerms::class,
            'advance_amount_bdt' => 'string',
            'advance_due_at' => 'immutable_datetime',
            'buyer_snapshot' => 'array',
            'supplier_snapshot' => 'array',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function hasSuspendedParticipant(): bool
    {
        return $this->buyer->isSuspended() || $this->supplier->isSuspended();
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id')->orderBy('created_at')->orderBy('id');
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class, 'order_id')->orderByDesc('created_at');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'order_id')->orderBy('sequence_no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id')->orderByDesc('created_at');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'order_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'order_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'order_id')->orderByDesc('created_at');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'order_id')->orderBy('created_at')->orderBy('id');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class, 'order_id')->orderByDesc('created_at');
    }

    /**
     * Derived delivery state: pending, partially_dispatched, dispatched, partially_delivered, delivered.
     */
    public function derivedDeliveryState(): string
    {
        $this->loadMissing(['shipments.items', 'shipments.shortageSettlement']);
        $shipments = $this->shipments;
        if ($shipments->isEmpty()) {
            return 'pending';
        }

        $activeShipments = $shipments->filter(fn (Shipment $s) => $s->status !== ShipmentStatus::Cancelled);
        if ($activeShipments->isEmpty()) {
            return 'pending';
        }

        $totalSlots = $activeShipments->count();
        $deliveredSlots = $activeShipments->filter(
            fn (Shipment $shipment) => $shipment->status === ShipmentStatus::Delivered && ! $shipment->hasShortReceipt()
        )->count();
        $dispatchedOrBeyond = $activeShipments->filter(
            fn (Shipment $s) => in_array($s->status, [ShipmentStatus::Dispatched, ShipmentStatus::InTransit, ShipmentStatus::Delivered], true)
        )->count();

        if ($deliveredSlots === $totalSlots) {
            return 'delivered';
        }

        if ($this->allShipmentsAccountedFor()) {
            return 'settled_shortage';
        }

        if ($deliveredSlots > 0 || $activeShipments->contains(
            fn (Shipment $shipment) => $shipment->hasShortReceipt() && $shipment->items->contains(
                fn (ShipmentItem $item) => Decimal::isPositive($item->received_quantity, Decimal::QTY_SCALE)
            )
        )) {
            return 'partially_delivered';
        }

        if ($dispatchedOrBeyond === $totalSlots) {
            return 'dispatched';
        }

        if ($dispatchedOrBeyond > 0) {
            return 'partially_dispatched';
        }

        return 'pending';
    }

    public function hasIncompleteReceipt(): bool
    {
        $this->loadMissing(['shipments.items', 'shipments.shortageSettlement']);

        return $this->shipments->contains(
            fn (Shipment $shipment) => $shipment->shortageSettlement === null && $shipment->hasShortReceipt()
        );
    }

    public function allShipmentsDeliveredInFull(): bool
    {
        $shipments = $this->shipments()->with('items')->get();
        if ($shipments->count() !== $this->agreed_shipment_count) {
            return false;
        }

        foreach ($shipments as $shipment) {
            if ($shipment->status !== ShipmentStatus::Delivered || $shipment->items->isEmpty() || $shipment->hasShortReceipt()) {
                return false;
            }
            foreach ($shipment->items as $item) {
                if (Decimal::comp($item->received_quantity, $item->allocated_quantity, Decimal::QTY_SCALE) < 0) {
                    return false;
                }
            }
        }

        return true;
    }

    public function allShipmentsAccountedFor(): bool
    {
        $this->loadMissing(['shipments.items', 'shipments.shortageSettlement']);

        return $this->shipments->count() === $this->agreed_shipment_count
            && $this->shipments->every(fn (Shipment $shipment) => $shipment->isAccountedFor()
                || ($shipment->status === ShipmentStatus::Cancelled
                    && in_array($shipment->id, $this->undispatchedSettlement?->shipment_ids ?? [], true)));
    }

    public function undispatchedSettlement(): HasOne
    {
        return $this->hasOne(UndispatchedSettlement::class);
    }

    public function shortageAdjustments(bool $includeUndispatched = false): array
    {
        $this->loadMissing('shipments.shortageSettlement');
        $items = [];
        $delivery = '0.00';

        $settlements = $this->shipments->pluck('shortageSettlement')->filter();
        if ($includeUndispatched && $this->undispatchedSettlement !== null) {
            $settlements->push($this->undispatchedSettlement);
        }

        foreach ($settlements as $settlement) {
            $delivery = Decimal::add($delivery, $settlement->delivery_credit_bdt);
            foreach ($settlement->items as $item) {
                $id = $item['order_item_id'];
                $items[$id] = [
                    'missing_quantity' => Decimal::add($items[$id]['missing_quantity'] ?? 0, $item['missing_quantity'], Decimal::QTY_SCALE),
                    'material_credit_bdt' => Decimal::add($items[$id]['material_credit_bdt'] ?? 0, $item['material_credit_bdt']),
                ];
            }
        }

        return ['items' => $items, 'delivery_credit_bdt' => $delivery];
    }

    /** Material retained by the buyer before any subsequent full physical return. */
    public function fulfilledItems(): array
    {
        $credits = $this->shortageAdjustments(true)['items'];
        $this->loadMissing('items');
        $fulfilled = [];

        foreach ($this->items as $item) {
            $credit = $credits[$item->id] ?? null;
            $quantity = Decimal::sub($item->quantity, $credit['missing_quantity'] ?? 0, Decimal::QTY_SCALE);
            if (Decimal::isZero($quantity, Decimal::QTY_SCALE)) {
                continue;
            }

            $fulfilled[$item->id] = [
                'item' => $item,
                'quantity' => $quantity,
                'kg' => $item->kg_per_bundle === null ? $quantity : Decimal::mul($quantity, $item->kg_per_bundle, Decimal::QTY_SCALE),
                'material_revenue_bdt' => Decimal::sub($item->line_total_bdt, $credit['material_credit_bdt'] ?? 0),
            ];
        }

        return $fulfilled;
    }
}

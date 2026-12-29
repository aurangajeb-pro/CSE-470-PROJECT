<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Shipment extends Model
{
    protected $fillable = [
        'order_id',
        'sequence_no',
        'transporter_name',
        'transporter_contact',
        'vehicle_reference',
        'tracking_reference',
        'delivery_charge_bdt',
        'status',
        'estimated_delivery_at',
        'dispatched_at',
        'delivered_at',
        'receipt_recorded_at',
        'proof_of_delivery',
    ];

    protected function casts(): array
    {
        return [
            'sequence_no' => 'integer',
            'delivery_charge_bdt' => 'string',
            'status' => ShipmentStatus::class,
            'estimated_delivery_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'receipt_recorded_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShipmentItem::class, 'shipment_id');
    }

    public function shortageSettlement(): HasOne
    {
        return $this->hasOne(ShipmentShortageSettlement::class);
    }

    public function isAccountedFor(): bool
    {
        return $this->shortageSettlement !== null || ($this->status === ShipmentStatus::Delivered
            && $this->items->isNotEmpty() && $this->items->every(
                fn (ShipmentItem $item) => Decimal::comp($item->received_quantity, $item->allocated_quantity, Decimal::QTY_SCALE) === 0
            ));
    }

    public function hasRecordedReceipt(): bool
    {
        return $this->receipt_recorded_at !== null || $this->delivered_at !== null;
    }

    public function hasShortReceipt(): bool
    {
        return $this->hasRecordedReceipt() && $this->items->contains(
            fn (ShipmentItem $item) => Decimal::comp($item->received_quantity, $item->dispatched_quantity, Decimal::QTY_SCALE) < 0
        );
    }
}

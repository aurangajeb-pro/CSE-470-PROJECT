<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentItem extends Model
{
    protected $fillable = [
        'shipment_id',
        'order_item_id',
        'allocated_quantity',
        'dispatched_quantity',
        'received_quantity',
    ];

    protected function casts(): array
    {
        return [
            'allocated_quantity' => 'string',
            'dispatched_quantity' => 'string',
            'received_quantity' => 'string',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}

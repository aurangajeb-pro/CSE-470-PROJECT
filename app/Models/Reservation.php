<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    protected $fillable = [
        'order_item_id',
        'listing_id',
        'quantity_kg',
        'remaining_kg',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'quantity_kg' => 'string',
            'remaining_kg' => 'string',
            'status' => ReservationStatus::class,
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }
}

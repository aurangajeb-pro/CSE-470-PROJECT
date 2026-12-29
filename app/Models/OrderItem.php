<?php

namespace App\Models;

use App\Enums\SaleUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'listing_id',
        'batch_id',
        'material_snapshot',
        'sale_unit',
        'quantity',
        'kg_per_bundle',
        'quantity_kg',
        'unit_price_bdt',
        'unit_cost_bdt',
        'line_total_bdt',
    ];

    protected function casts(): array
    {
        return [
            'material_snapshot' => 'array',
            'sale_unit' => SaleUnit::class,
            'quantity' => 'string',
            'kg_per_bundle' => 'string',
            'quantity_kg' => 'string',
            'unit_price_bdt' => 'string',
            'unit_cost_bdt' => 'string',
            'line_total_bdt' => 'string',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(Reservation::class, 'order_item_id');
    }

    public function shipmentItems(): HasMany
    {
        return $this->hasMany(ShipmentItem::class, 'order_item_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'order_item_id');
    }
}

<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\RecordStatus;
use App\Enums\SaleUnit;
use App\Enums\UserStatus;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Listing extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'supplier_id',
        'channel',
        'sale_unit',
        'kg_per_bundle',
        'unit_price_bdt',
        'min_order_quantity',
        'allocated_kg',
        'reserved_kg',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'sale_unit' => SaleUnit::class,
            'kg_per_bundle' => 'string',
            'unit_price_bdt' => 'string',
            'min_order_quantity' => 'string',
            'allocated_kg' => 'string',
            'reserved_kg' => 'string',
            'status' => RecordStatus::class,
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function rfqs(): HasMany
    {
        return $this->hasMany(Rfq::class, 'listing_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'listing_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'listing_id');
    }

    public function availableKg(): string
    {
        return Decimal::sub($this->allocated_kg, $this->reserved_kg, Decimal::QTY_SCALE);
    }

    public function availableSaleQuantity(): string
    {
        $availableKg = $this->availableKg();
        if ($this->sale_unit === SaleUnit::Bundle) {
            return (string) Decimal::floorDiv($availableKg, $this->kg_per_bundle);
        }

        return $availableKg;
    }

    public function isActive(): bool
    {
        return $this->status === RecordStatus::Active;
    }

    public function scopeAvailableForTrade(Builder $query): Builder
    {
        return $query->where('status', RecordStatus::Active->value)
            ->whereHas('batch', fn (Builder $batch) => $batch->where('status', RecordStatus::Active->value))
            ->whereHas('supplier', fn (Builder $supplier) => $supplier->where('status', UserStatus::Active->value))
            ->whereRaw('(allocated_kg - reserved_kg) >= min_order_quantity * CASE WHEN sale_unit = ? THEN kg_per_bundle ELSE 1 END', [SaleUnit::Bundle->value]);
    }

    public function isAvailableForTrade(): bool
    {
        return $this->isActive()
            && $this->batch->status === RecordStatus::Active
            && $this->supplier->isActive()
            && Decimal::comp($this->availableSaleQuantity(), $this->min_order_quantity, Decimal::QTY_SCALE) >= 0;
    }
}

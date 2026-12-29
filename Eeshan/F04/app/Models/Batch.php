<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Batch extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'material_type',
        'composition',
        'color',
        'condition',
        'cost_per_kg_bdt',
        'on_hand_kg',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'cost_per_kg_bdt' => 'string',
            'on_hand_kg' => 'string',
            'status' => RecordStatus::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'batch_id');
    }

    public function qualityInspections(): HasMany
    {
        return $this->hasMany(QualityInspection::class, 'batch_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function latestQualityInspection(): HasOne
    {
        return $this->hasOne(QualityInspection::class, 'batch_id')->latestOfMany();
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'batch_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function allocatedKg(): string
    {
        $total = '0.000';
        foreach ($this->listings as $listing) {
            $total = Decimal::add($total, $listing->allocated_kg, Decimal::QTY_SCALE);
        }

        return $total;
    }

    public function unallocatedKg(): string
    {
        return Decimal::sub($this->on_hand_kg, $this->allocatedKg(), Decimal::QTY_SCALE);
    }
}

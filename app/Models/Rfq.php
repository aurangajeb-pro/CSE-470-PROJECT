<?php

namespace App\Models;

use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Rfq extends Model
{
    use HasFactory;

    protected $fillable = [
        'listing_id',
        'buyer_id',
        'supplier_id',
        'requested_quantity',
        'proposed_unit_price_bdt',
        'expires_at',
        'status',
        'delivery_address',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'string',
            'proposed_unit_price_bdt' => 'string',
            'expires_at' => 'immutable_datetime',
            'status' => RfqStatus::class,
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'rfq_id')->orderBy('revision');
    }

    public function activeQuotation(): HasOne
    {
        return $this->hasOne(Quotation::class, 'rfq_id')
            ->whereIn('status', [QuotationStatus::Pending->value, QuotationStatus::Accepted->value]);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'rfq_id');
    }
}

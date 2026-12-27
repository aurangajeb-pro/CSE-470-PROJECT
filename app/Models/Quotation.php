<?php

namespace App\Models;

use App\Enums\PaymentTerms;
use App\Enums\QuotationStatus;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quotation extends Model
{
    use HasFactory;

    protected $fillable = [
        'rfq_id',
        'offered_by_user_id',
        'revision',
        'quantity',
        'unit_price_bdt',
        'delivery_charge_bdt',
        'delivery_terms',
        'planned_shipment_count',
        'payment_terms',
        'advance_amount_bdt',
        'expires_at',
        'status',
        'accepted_at',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'quantity' => 'string',
            'unit_price_bdt' => 'string',
            'delivery_charge_bdt' => 'string',
            'planned_shipment_count' => 'integer',
            'payment_terms' => PaymentTerms::class,
            'advance_amount_bdt' => 'string',
            'expires_at' => 'immutable_datetime',
            'status' => QuotationStatus::class,
            'accepted_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function offeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_by_user_id');
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class, 'quotation_id');
    }

    public function subtotalBdt(): string
    {
        return Decimal::mul($this->quantity, $this->unit_price_bdt, Decimal::MONEY_SCALE);
    }

    public function totalBdt(): string
    {
        return Decimal::add($this->subtotalBdt(), $this->delivery_charge_bdt, Decimal::MONEY_SCALE);
    }

    public function isExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->expires_at);
    }
}

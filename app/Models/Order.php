<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentTerms;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id')->orderByDesc('created_at');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'order_id')->orderByDesc('created_at');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'order_id')->orderBy('created_at')->orderBy('id');
    }

}

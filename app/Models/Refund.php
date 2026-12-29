<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Refund extends Model
{
    protected $fillable = [
        'order_id',
        'payment_id',
        'return_request_id',
        'amount_bdt',
        'status',
        'reviewed_by_user_id',
        'completed_at',
        'operation_key',
    ];

    protected function casts(): array
    {
        return [
            'amount_bdt' => 'string',
            'status' => RefundStatus::class,
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class, 'refund_id');
    }

}

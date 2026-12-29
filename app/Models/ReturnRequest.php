<?php

namespace App\Models;

use App\Enums\ReturnRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnRequest extends Model
{
    protected $fillable = [
        'order_id',
        'requested_by_user_id',
        'reason',
        'status',
        'reviewed_by_user_id',
        'reviewed_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReturnRequestStatus::class,
            'reviewed_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'return_request_id');
    }
}

<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends Model
{
    protected $fillable = [
        'order_id',
        'opened_by_user_id',
        'category',
        'description',
        'supporting_details',
        'status',
        'resolution',
        'resolved_by_user_id',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(DisputeUpdate::class, 'dispute_id')->orderBy('created_at')->orderBy('id');
    }
}

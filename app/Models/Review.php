<?php

namespace App\Models;

use App\Enums\ReviewModerationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $fillable = [
        'order_item_id',
        'buyer_id',
        'supplier_id',
        'supplier_rating',
        'material_rating',
        'body',
        'moderation_status',
        'moderation_reason',
        'moderated_by_user_id',
        'moderated_at',
    ];

    protected function casts(): array
    {
        return [
            'supplier_rating' => 'integer',
            'material_rating' => 'integer',
            'moderation_status' => ReviewModerationStatus::class,
            'moderated_at' => 'immutable_datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by_user_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentShortageSettlement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'approved_by_user_id', 'approved_at', 'reason', 'evidence_path', 'items',
        'material_credit_bdt', 'delivery_credit_bdt',
    ];

    protected function casts(): array
    {
        return ['approved_at' => 'immutable_datetime', 'items' => 'array'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}

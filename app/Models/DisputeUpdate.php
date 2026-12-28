<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisputeUpdate extends Model
{
    protected $fillable = [
        'dispute_id',
        'actor_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
        ];
    }

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class, 'dispute_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

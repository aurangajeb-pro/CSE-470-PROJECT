<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UndispatchedSettlement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'administrator_id', 'approved_at', 'reason', 'evidence_path',
        'items', 'shipment_ids', 'material_credit_bdt', 'delivery_credit_bdt',
    ];

    protected function casts(): array
    {
        return ['items' => 'array', 'shipment_ids' => 'array', 'approved_at' => 'immutable_datetime'];
    }
}

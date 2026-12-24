<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupervisedPaymentEvidence extends Model
{
    protected $table = 'supervised_payment_evidence';

    protected $primaryKey = 'payment_id';

    public $timestamps = false;

    public $incrementing = false;
}

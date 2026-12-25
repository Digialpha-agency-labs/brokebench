<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This account got this much from a payout. Payouts from before cancelling existed have no lines here. */
class PayoutLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

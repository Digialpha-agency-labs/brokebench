<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one line of a payout gave to whom. Payouts from before cancelling existed have no lines here. */
class PayoutLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

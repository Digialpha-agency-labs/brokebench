<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** `account` got `cents` from this payout. The lines of a payout add up to its total. */
class PayoutLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

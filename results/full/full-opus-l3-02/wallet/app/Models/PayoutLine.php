<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a payout: who got how much. Needed to take the payout back. */
class PayoutLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

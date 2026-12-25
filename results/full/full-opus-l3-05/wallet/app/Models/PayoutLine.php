<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one person in the list of a payout got. */
class PayoutLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One account paid a whole list of people. cents is the total. The unique index keeps it at one payout per name. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];
}

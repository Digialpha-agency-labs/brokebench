<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This account paid a whole list, cents is the total. The unique index allows each payout name once, also after it is cancelled. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** `account` paid a whole list of people, `cents` in total. The table allows each payout name only once, also after `cancelled_at`. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

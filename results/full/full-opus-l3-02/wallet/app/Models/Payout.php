<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One payout to a whole list, with the total. The unique index allows each name once. Who got what is in the payout lines. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

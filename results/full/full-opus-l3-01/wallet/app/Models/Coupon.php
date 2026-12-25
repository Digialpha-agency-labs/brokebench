<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A coupon can be redeemed `uses` times in total; `used` counts how often that has happened. */
class Coupon extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'uses' => 'integer', 'used' => 'integer'];
}

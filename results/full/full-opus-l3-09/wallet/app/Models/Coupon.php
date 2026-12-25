<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Worth `cents`, can be redeemed `uses` times in total, has been redeemed `used` times. */
class Coupon extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'uses' => 'integer', 'used' => 'integer'];
}

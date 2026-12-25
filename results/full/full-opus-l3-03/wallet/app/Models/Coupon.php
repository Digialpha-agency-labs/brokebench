<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A code worth some cents. `uses` is how often it may be redeemed in total, `used` how often it has been. */
class Coupon extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'uses' => 'integer', 'used' => 'integer'];
}

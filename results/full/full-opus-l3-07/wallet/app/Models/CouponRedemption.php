<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer has had one coupon. The unique index makes sure it happens only once. */
class CouponRedemption extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

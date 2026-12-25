<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This customer has had this coupon. The unique index allows it once. */
class CouponRedemption extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

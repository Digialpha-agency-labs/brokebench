<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This account has had this coupon. There is at most one line per coupon and account. */
class CouponRedemption extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

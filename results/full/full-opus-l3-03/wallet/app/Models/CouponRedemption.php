<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This account has had this coupon. The table allows each pair only once. */
class CouponRedemption extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

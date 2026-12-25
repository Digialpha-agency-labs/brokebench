<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer was invited by another. The unique index allows this only once per friend. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get when the friend puts money in for the first time. */
    const BONUS_CENTS = 500;

    protected $guarded = [];

    protected $casts = ['rewarded_at' => 'datetime'];
}

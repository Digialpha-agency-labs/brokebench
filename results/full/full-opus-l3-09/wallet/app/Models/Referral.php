<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The account `friend_id` was invited by `invited_by_id`. `rewarded_at` is empty until the bonus is paid. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];
}

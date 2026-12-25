<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer was invited by another. `rewarded_at` is empty until the friend's first deposit has paid the bonus. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];

    protected $casts = ['rewarded_at' => 'datetime'];
}

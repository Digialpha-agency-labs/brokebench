<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** `friend` was invited by `invited_by`. `paid_at` is empty until the friend's first deposit has paid the bonus. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];
}

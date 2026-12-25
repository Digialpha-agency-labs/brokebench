<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer was invited by another. The unique index on friend makes sure it happens only once. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This friend was invited by this customer. The table allows one per friend. paid_at is set once both have the bonus. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];
}

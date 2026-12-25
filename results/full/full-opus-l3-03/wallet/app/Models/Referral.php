<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** `invited_by` brought `friend`. The table allows each friend only once. `paid_at` is empty until the bonus is paid. */
class Referral extends Model
{
    const UPDATED_AT = null;

    /** What the friend and the inviter each get, in cents. */
    const BONUS = 500;

    protected $guarded = [];
}

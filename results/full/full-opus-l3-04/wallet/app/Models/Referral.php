<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer was invited by another one. The unique index keeps it at one time per friend. paid_at is set once the bonus is paid. */
class Referral extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime'];
}

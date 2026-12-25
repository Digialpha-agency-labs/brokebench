<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Somebody has invited a friend. paid_at is set once the bonus has been given. */
class Referral extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

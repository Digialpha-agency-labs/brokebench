<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This friend was invited by this customer. The unique index allows it once per friend. paid_at is empty until the bonus is paid. */
class Referral extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];
}

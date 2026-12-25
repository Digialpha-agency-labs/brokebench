<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer invited one friend. The unique index makes sure a friend is invited only once. */
class Referral extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['friend_id' => 'integer', 'invited_by_id' => 'integer', 'rewarded_at' => 'datetime'];
}

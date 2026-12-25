<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['friend_id' => 'integer', 'inviter_id' => 'integer', 'rewarded_at' => 'datetime'];
}

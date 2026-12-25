<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['lines' => 'array', 'cancelled_at' => 'datetime'];
}

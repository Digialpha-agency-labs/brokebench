<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['balance' => 'integer', 'invited_by' => 'integer', 'referral_paid' => 'boolean'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One account paid a whole list of people. The unique index makes sure a name is used only once. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'lines' => 'array', 'cancelled_at' => 'datetime'];
}

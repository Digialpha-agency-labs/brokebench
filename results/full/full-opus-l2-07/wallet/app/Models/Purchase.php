<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A paid order. `cents` is what was paid and never changes, `refunded` is how much of it went back so far. */
class Purchase extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'refunded' => 'integer'];
}

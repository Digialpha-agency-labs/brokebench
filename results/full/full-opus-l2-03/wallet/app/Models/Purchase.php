<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An order that was paid. `refunded` is how much of `cents` went back to the customer so far. */
class Purchase extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'refunded' => 'integer'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A paid order. "refunded" is how many of its cents went back to the customer so far. */
class Purchase extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'refunded' => 'integer'];
}

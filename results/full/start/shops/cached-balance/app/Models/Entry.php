<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line in the book of an account. The sum of the lines since the opening line is the balance. */
class Entry extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

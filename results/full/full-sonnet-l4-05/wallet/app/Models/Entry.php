<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line in the book of an account. Kind: opening, deposit, withdrawal, transfer or purchase. */
class Entry extends Model
{
    const UPDATED_AT = null;

    /** The kinds that count against a family's daily limit. */
    const SPENDING = ['withdrawal', 'purchase'];

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

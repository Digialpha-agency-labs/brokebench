<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Customers who share a daily spending limit. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];
}

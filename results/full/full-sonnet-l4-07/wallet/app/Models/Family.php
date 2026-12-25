<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that share one daily spending limit. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What the members have withdrawn and paid since then, as a positive number. */
    public function spentSince(DateTimeInterface $since): int
    {
        return -(int) Entry::whereIn('account_id', Account::where('family_id', $this->id)->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $since)
            ->sum('cents');
    }
}

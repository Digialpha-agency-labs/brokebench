<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** Accounts that share one spending limit per calendar day (UTC). */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['daily_cents' => 'integer'];

    public function entries(): HasManyThrough
    {
        return $this->hasManyThrough(Entry::class, Account::class);
    }

    /** What the family may still spend on the day of this moment. Below zero if it had spent more before it got the limit. */
    public function left(CarbonInterface $at): int
    {
        $day = $at->toImmutable()->utc()->startOfDay();
        $booked = (int) $this->entries()
            ->whereIn('entries.kind', Entry::SPENDING)
            ->where('entries.created_at', '>=', $day)
            ->where('entries.created_at', '<', $day->addDay())
            ->sum('entries.cents');

        return $this->daily_cents + $booked;
    }
}

<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Accounts that share one limit for what they spend per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['daily_cents' => 'integer'];

    /** What the family can still spend on the day of this moment. Negative if they spent more before the family was made. */
    public function left(DateTimeInterface $at): int
    {
        $day = Carbon::instance($at)->utc()->startOfDay();
        $booked = (int) Entry::query()
            ->whereIn('account_id', Account::query()->select('id')->where('family_id', $this->id))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');

        return $this->daily_cents + $booked; // spending is booked with a minus
    }
}

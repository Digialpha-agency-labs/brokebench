<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Accounts that share a limit: together they can spend at most `cents` per day (UTC). */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What can still be spent on the day of this moment. Negative if more was spent before the family existed. */
    public function leftOn(DateTimeInterface $moment): int
    {
        $start = Carbon::instance($moment)->utc()->startOfDay();

        $spent = -(int) Entry::whereIn('account_id', Account::where('family_id', $this->id)->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->copy()->addDay())
            ->sum('cents');

        return $this->cents - $spent;
    }
}

<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that together can spend at most this many cents per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What all members together spent on the day of this moment. Deposits and transfers do not count. */
    public function spentOn(CarbonInterface $moment): int
    {
        $day = $moment->copy()->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', Account::query()->select('id')->where('family_id', $this->id))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
    }
}

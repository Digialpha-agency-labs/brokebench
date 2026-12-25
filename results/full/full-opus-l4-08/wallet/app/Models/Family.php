<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Customers who belong together. All of them together can spend at most `cents` per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What all members together have spent on the day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        $day = $moment->toImmutable()->utc()->startOfDay();

        return -(int) Entry::whereIn('account_id', Account::select('id')->where('family_id', $this->id))
            ->whereIn('kind', Entry::SPENDING)
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->addDay())
            ->sum('cents');
    }
}

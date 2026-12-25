<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Customers who belong together. All of them together can spend at most `cents` per calendar day in UTC. */
class Family extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What the members spent together on the UTC day of this moment. Deposits and transfers do not count. */
    public function spentOn(CarbonInterface $moment): int
    {
        $day = $moment->copy()->utc()->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', Account::query()->select('id')->where('family_id', $this->id))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
    }
}

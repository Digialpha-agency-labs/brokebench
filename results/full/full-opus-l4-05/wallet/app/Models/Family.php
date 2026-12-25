<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Accounts that belong together. All of them together spend at most `cents` per calendar day in UTC. */
class Family extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What the members may still spend on the day of this moment. Below zero if they spent more before they were a family. */
    public function left(CarbonInterface $moment): int
    {
        $day = $moment->copy()->utc()->startOfDay();

        return $this->cents + (int) Entry::query()
            ->whereIn('account_id', $this->accounts()->select('id'))
            ->whereIn('kind', Entry::SPENDING)
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
    }
}

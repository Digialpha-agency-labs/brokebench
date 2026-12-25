<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Accounts that share one daily spending limit. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What all members together withdrew and paid on the calendar day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        $start = $moment->toImmutable()->utc()->startOfDay();

        return -(int) Entry::whereIn('account_id', $this->accounts()->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->addDay())
            ->sum('cents');
    }
}

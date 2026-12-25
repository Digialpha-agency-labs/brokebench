<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Accounts that share a daily spending limit of `cents`. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What may still be spent on the day of this moment. Negative if more was spent before the family was made. */
    public function leftOn(CarbonInterface $moment): int
    {
        $start = $moment->copy()->startOfDay();
        $spent = -(int) Entry::whereIn('account_id', $this->accounts()->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->copy()->addDay())
            ->sum('cents');

        return $this->cents - $spent;
    }
}

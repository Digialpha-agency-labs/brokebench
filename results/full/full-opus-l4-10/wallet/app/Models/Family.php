<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that belong together. All of them together spend at most `cents` per calendar day (UTC). */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What all members together have spent on the day of this moment. Deposits and transfers do not count. */
    public function spentOn(CarbonInterface $moment): int
    {
        return -(int) Entry::query()
            ->whereIn('account_id', Account::query()->select('id')->where('family_id', $this->id))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $moment->copy()->startOfDay())
            ->where('created_at', '<', $moment->copy()->addDay()->startOfDay())
            ->sum('cents');
    }
}

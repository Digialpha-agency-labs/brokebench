<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that share a daily spending limit. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What the members withdrew and paid on the UTC day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        $start = $moment->avoidMutation()->utc()->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', Account::where('family_id', $this->id)->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->avoidMutation()->addDay())
            ->sum('cents');
    }
}

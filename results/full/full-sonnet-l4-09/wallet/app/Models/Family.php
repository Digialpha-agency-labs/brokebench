<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that share a limit on what they spend per day (UTC). */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What all members together have withdrawn and paid on the day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        return -(int) Entry::whereIn('account_id', Account::where('family_id', $this->id)->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $moment->copy()->startOfDay())
            ->where('created_at', '<', $moment->copy()->startOfDay()->addDay())
            ->sum('cents');
    }
}

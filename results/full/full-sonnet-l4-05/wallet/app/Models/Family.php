<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Accounts that share a daily spending limit of `cents`. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /** What the members may still spend on the UTC day of $now. Negative if they are already over. */
    public function leftOn(CarbonInterface $now): int
    {
        $day = $now->toImmutable()->utc()->startOfDay();

        $booked = (int) Entry::query()
            ->whereIn('account_id', Account::where('family_id', $this->id)->select('id'))
            ->whereIn('kind', Entry::SPENDING)
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->addDay())
            ->sum('cents');

        // Spending is booked as negative cents.
        return $this->cents + $booked;
    }
}

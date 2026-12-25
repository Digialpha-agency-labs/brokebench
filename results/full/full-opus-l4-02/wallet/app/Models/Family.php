<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Accounts that together can spend at most this many cents per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What all members together have spent on the day of this moment. */
    public function spentOn(DateTimeInterface $moment): int
    {
        $day = Carbon::instance($moment)->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', $this->accounts()->select('id'))
            ->whereIn('kind', Entry::SPENDING)
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
    }
}

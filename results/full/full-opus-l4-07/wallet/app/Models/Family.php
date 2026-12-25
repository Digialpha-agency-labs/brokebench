<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Accounts that share a daily limit. Its cents are what they can spend together per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What all members together have withdrawn and purchased on the day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        $day = $moment->copy()->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', $this->accounts()->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
    }
}

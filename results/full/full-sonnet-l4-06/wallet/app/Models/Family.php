<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Accounts that share one daily spending limit, in cents. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** What all members together withdrew and paid on the UTC day of this moment. */
    public function spentOn(CarbonInterface $moment): int
    {
        return -(int) Entry::whereIn('account_id', $this->accounts()->pluck('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->whereBetween('created_at', [$moment->copy()->startOfDay(), $moment->copy()->endOfDay()])
            ->sum('cents');
    }
}

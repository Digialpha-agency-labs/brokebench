<?php

namespace App\Models;

use App\Support\Refused;
use Illuminate\Database\Eloquent\Model;

/** Accounts that share one spending limit per calendar day (UTC). */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['daily_cents' => 'integer'];

    /**
     * 409 if the family of this account has less than this left for today. Without a family there is no limit.
     *
     * The family stays locked for the rest of the transaction, so its members spend one after the other.
     * Call this after Account::hold() and before any read without a lock, such as balance(): the first such
     * read fixes what the transaction sees, and it would miss what another member has just spent.
     */
    public static function allow(Account $account, int $cents): void
    {
        if ($account->family_id === null) {
            return;
        }

        $family = static::whereKey($account->family_id)->lockForUpdate()->firstOrFail();
        if ($cents > $family->daily_cents - $family->spentToday()) {
            throw new Refused(409, 'More than the family has left for today');
        }
    }

    private function spentToday(): int
    {
        $today = now('UTC')->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', Account::query()->select('id')->where('family_id', $this->id))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $today->copy()->addDay())
            ->sum('cents');
    }
}

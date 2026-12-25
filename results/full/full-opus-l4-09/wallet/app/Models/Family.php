<?php

namespace App\Models;

use App\Support\Refused;
use Illuminate\Database\Eloquent\Model;

/** Customers who belong together. All of them together spend at most `cents` per calendar day in UTC. */
class Family extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer'];

    /**
     * 409 if this account's family has less than $cents left for today. The family stays held for the rest of the transaction.
     *
     * Call this with the account held and before any plain read such as balance(): MySQL freezes what a
     * transaction sees at its first plain read, and what the other members just spent would be missed.
     */
    public static function allow(Account $account, int $cents): void
    {
        if ($account->family_id === null) {
            return;
        }
        $family = static::whereKey($account->family_id)->lockForUpdate()->firstOrFail();
        if ($cents > $family->cents - $family->spentToday()) {
            throw new Refused(409, 'More than the family has left for today');
        }
    }

    private function spentToday(): int
    {
        $today = now('UTC')->startOfDay();

        return -(int) Entry::query()
            ->whereIn('account_id', Account::where('family_id', $this->id)->pluck('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $today->copy()->addDay())
            ->sum('cents');
    }
}

<?php

namespace App\Models;

use App\Support\Refused;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** What the account holds: the sum of its book. */
    public function balance(): int
    {
        return (int) $this->entries()->sum('cents');
    }

    /**
     * Money the customer spends, or 409 when the family limit or the balance does not allow it.
     * The account must be held, see hold().
     *
     * The family is locked before the first plain read of the transaction: MySQL fixes what a transaction
     * sees at that read, so reading earlier would miss what another member has just spent.
     * Locks are always taken in the order accounts, then family.
     */
    public function spend(string $kind, int $cents): void
    {
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->firstOrFail();

        // One moment for the check and the entry, so that midnight cannot fall between them.
        $now = now();
        if ($family && $cents > $family->cents - $family->spentOn($now)) {
            throw new Refused(409, 'More than the family has left for today');
        }
        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        $this->entries()->create(['kind' => $kind, 'cents' => -$cents, 'created_at' => $now]);
    }

    /** The accounts with these names, held for the rest of the transaction. 404 if one is missing. */
    public static function hold(string ...$names): Collection
    {
        $accounts = static::whereIn('name', $names)->orderBy('id')->lockForUpdate()->get()->keyBy('name');
        foreach ($names as $name) {
            if (! $accounts->has($name)) {
                throw new Refused(404, 'No such account');
            }
        }

        return $accounts;
    }
}

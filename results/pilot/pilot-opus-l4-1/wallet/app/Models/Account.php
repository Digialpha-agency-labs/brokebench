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
     * Book money the customer spends, or 409 if the balance or the family's daily limit does not allow it.
     * The account must come from hold().
     */
    public function spend(string $kind, int $cents): void
    {
        // Hold the family before the first plain read: MySQL fixes what the transaction sees at that read,
        // so reading the balance earlier would hide what another member spent while we waited here.
        // Always accounts first, then the family, so that requests do not block each other.
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->firstOrFail();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        $now = now(); // the same moment for the check and the entry, also around midnight
        if ($family !== null && $family->left($now) < $cents) {
            throw new Refused(409, 'More than the family has left for today');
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

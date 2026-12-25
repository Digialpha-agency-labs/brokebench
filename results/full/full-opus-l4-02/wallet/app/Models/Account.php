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
     * Money goes out as a withdrawal or purchase. 409 if the account or its family does not have enough left.
     * The account must be held, and nothing may be read without a lock before this in the transaction:
     * the first such read fixes what MySQL shows us, so it has to come after the family is locked.
     */
    public function spend(string $kind, int $cents): void
    {
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->firstOrFail();
        // One moment for the check and the entry, so that both are on the same day around midnight.
        $now = now();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        if ($family !== null && $cents > $family->cents - $family->spentOn($now)) {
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

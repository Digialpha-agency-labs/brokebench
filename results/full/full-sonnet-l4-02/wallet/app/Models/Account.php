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

    /** Money leaves the wallet for the shop or in cash. The account must be held. */
    public function spend(string $kind, int $cents): void
    {
        // Lock the family before the first sum: under REPEATABLE READ an earlier read would miss what other members just spent.
        $family = $this->family_id ? Family::lockForUpdate()->findOrFail($this->family_id) : null;
        // Taken after the lock, so the day that is checked is the day that is booked.
        $now = now();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        if ($family && $family->leftOn($now) < $cents) {
            throw new Refused(409, 'Over the family limit for today');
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

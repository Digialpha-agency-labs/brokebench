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

    /** Money leaves the wallet for good. Call on a held account, before anything else reads in this transaction. */
    public function spend(string $kind, int $cents): void
    {
        // Members lock the family in turn. A plain read before this lock would miss what another member just spent.
        $family = $this->family_id === null ? null : Family::lockForUpdate()->findOrFail($this->family_id);

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }

        // One clock reading, so that the day we check is the day we book, also around midnight.
        $now = now();
        if ($family && $cents > $family->cents - $family->spentSince($now->copy()->startOfDay())) {
            throw new Refused(409, 'Over the daily limit of the family');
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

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

    /** Books a withdrawal or purchase, or refuses it. The account must be held. */
    public function spend(string $kind, int $cents): void
    {
        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }

        // Members queue on the family row. No plain SELECT may come before this lock in the
        // transaction, or MySQL's snapshot would miss what another member has just spent.
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->first();

        // One time for both the check and the entry, so they cannot fall on different days.
        $now = now();
        if ($family && $family->leftOn($now) < $cents) {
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

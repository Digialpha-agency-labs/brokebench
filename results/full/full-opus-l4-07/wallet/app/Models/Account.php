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
     * Money the customer spends: 409 if the account or the family's limit for today does not allow it.
     * The account must be held.
     *
     * The family is locked before anything is read without a lock. MySQL fixes what a transaction sees at its
     * first plain read, so reading the balance earlier would hide what other members spent while we waited.
     */
    public function spend(string $kind, int $cents): void
    {
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->first();
        $now = now();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        if ($family && $cents > $family->cents - $family->spentOn($now)) {
            throw new Refused(409, 'More than the family can still spend today');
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

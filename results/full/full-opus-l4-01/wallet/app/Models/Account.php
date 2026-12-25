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
     * Take money out as a withdrawal or purchase, or 409. The account must be held.
     *
     * The family is locked before anything is summed: MySQL fixes what a transaction sees at its
     * first plain read, so a sum after an earlier read would miss what the others just spent.
     */
    public function spend(string $kind, int $cents): void
    {
        $family = $this->family_id === null ? null : Family::query()->lockForUpdate()->findOrFail($this->family_id);
        $now = now();
        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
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

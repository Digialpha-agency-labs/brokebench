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
     * Money goes out, if the account has it and the family limit allows it. 409 if not.
     * The account must come from hold(), in the same transaction, with no plain read before this call.
     */
    public function spend(string $kind, int $cents): void
    {
        // Members spend one after the other. This lock must come before the first plain read (the balance):
        // that read fixes the snapshot, and an older one would miss what another member has just spent.
        $family = $this->family_id === null ? null : Family::whereKey($this->family_id)->lockForUpdate()->firstOrFail();

        // One moment for both the check and the entry, so that midnight cannot fall between them.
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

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

    /** Money is spent: a withdrawal or a purchase. The account must be held. */
    public function spend(string $kind, int $cents): void
    {
        // The family is locked before anything is summed: under REPEATABLE READ the first plain read
        // fixes what this transaction sees, and it must include what other members have just spent.
        $family = $this->family_id ? Family::lockForUpdate()->findOrFail($this->family_id) : null;
        $now = now();
        if ($family && $cents > $family->cents - $family->spentOn($now)) {
            throw new Refused(409, 'Over the daily limit of the family');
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

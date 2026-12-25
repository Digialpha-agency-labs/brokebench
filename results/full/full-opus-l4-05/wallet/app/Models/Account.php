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
     * Money leaves the wallet as a withdrawal or a purchase. The account must be held.
     *
     * The family is locked before anything is summed up: members spend one after the other, and the
     * sums (which MySQL reads from a snapshot taken at the first plain read) include what the others spent.
     */
    public function spend(string $kind, int $cents): void
    {
        $family = $this->family_id ? Family::query()->lockForUpdate()->find($this->family_id) : null;
        $now = now(); // after the lock, and the same moment for the check and the entry

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        if ($family && $family->left($now) < $cents) {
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

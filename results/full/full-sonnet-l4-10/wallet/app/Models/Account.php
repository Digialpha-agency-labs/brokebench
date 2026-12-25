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

    /** A withdrawal or a purchase. The account must be held, see hold(). */
    public function spend(string $kind, int $cents): void
    {
        // Lock the family before the first plain read: MySQL fixes what plain reads see at that moment,
        // so reading first could miss what another member has just spent.
        $family = $this->family_id === null ? null : Family::lockForUpdate()->findOrFail($this->family_id);
        $now = now();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }
        if ($family && $family->leftOn($now) < $cents) {
            throw new Refused(409, 'Over the daily limit of the family');
        }

        // The same moment as the check, so it cannot slip into the next day.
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

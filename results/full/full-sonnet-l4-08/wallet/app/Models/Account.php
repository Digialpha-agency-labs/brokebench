<?php

namespace App\Models;

use App\Support\Refused;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    /** Takes money out for a withdrawal or purchase, or says 409. The account must be held. */
    public function spend(string $kind, int $cents): void
    {
        // Lock the family before the first plain read: under REPEATABLE READ that read fixes what the sums below see.
        $family = $this->family_id === null ? null : DB::table('families')->where('id', $this->family_id)->lockForUpdate()->first();

        if ($this->balance() < $cents) {
            throw new Refused(409, 'Not enough money');
        }

        // One moment for both the check and the entry, so midnight cannot fall between them.
        $now = now();
        if ($family !== null && $cents > $family->daily_cents - $this->familySpentOn($now)) {
            throw new Refused(409, 'Over the daily limit of the family');
        }

        $this->entries()->create(['kind' => $kind, 'cents' => -$cents, 'created_at' => $now]);
    }

    private function familySpentOn(CarbonInterface $moment): int
    {
        $day = $moment->copy()->startOfDay();

        return -(int) Entry::whereIn('account_id', static::where('family_id', $this->family_id)->select('id'))
            ->whereIn('kind', ['withdrawal', 'purchase'])
            ->where('created_at', '>=', $day)
            ->where('created_at', '<', $day->copy()->addDay())
            ->sum('cents');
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

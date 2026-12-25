<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One account paid a whole list of people. `cents` is the total; the single amounts are in the book. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /** The reason in the book of everybody who is paid. Cancelling looks for it, so old payouts depend on this text. */
    public static function lineReason(string $payout, string $from): string
    {
        return "payout $payout from $from";
    }

    /**
     * What everybody in the list got, one entry for each line.
     *
     * @return Collection<int, Entry>
     */
    public function lines(): Collection
    {
        $reason = self::lineReason($this->payout, $this->account);

        // For the database `P-77` and `p-77` are the same reason, so compare again exactly.
        $lines = Entry::where('reason', $reason)->where('cents', '>', 0)->orderBy('id')->get()
            ->filter(fn (Entry $entry) => $entry->reason === $reason);

        // Never move money when the book does not match the payout.
        if ($lines->sum('cents') !== $this->cents) {
            throw new LogicException("The book does not match payout $this->payout");
        }

        return $lines;
    }
}

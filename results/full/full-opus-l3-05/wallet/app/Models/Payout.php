<?php

namespace App\Models;

use App\Support\Refused;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** One account paid a whole list of people. The unique index allows each payout name only once. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /** What the entry of the payer says. */
    public static function payerReason(string $payout): string
    {
        return "payout $payout";
    }

    /** What the entries of the people in the list say. */
    public static function receiverReason(string $payout, string $payer): string
    {
        return "payout $payout from $payer";
    }

    /**
     * The lines of this payout. This never changes once the payout is done.
     *
     * @return Collection<int, PayoutLine|Entry> each with an account and cents
     */
    public function whoGotWhat(): Collection
    {
        $lines = PayoutLine::where('payout_id', $this->id)->orderBy('id')->get();

        return $lines->isNotEmpty() ? $lines : $this->linesFromTheBook();
    }

    /**
     * Payouts from before the payout_lines table are only in the book, where the text tells which entries
     * belong to them. The database takes "p-77" for "P-77", so the text is compared again in PHP.
     *
     * @return Collection<int, Entry>
     */
    private function linesFromTheBook(): Collection
    {
        $paidReason = self::payerReason($this->payout);
        $paid = Entry::where('account', $this->account)->where('cents', -$this->cents)->where('reason', $paidReason)
            ->get()->first(fn (Entry $entry) => $entry->reason === $paidReason);

        // The payer's entry is always written before the others.
        $gotReason = self::receiverReason($this->payout, $this->account);
        $lines = $paid === null ? collect() : Entry::where('id', '>', $paid->id)->where('cents', '>', 0)->where('reason', $gotReason)
            ->orderBy('id')->get()->filter(fn (Entry $entry) => $entry->reason === $gotReason)->values();

        // Never take money from people when it is not certain that these are the right entries.
        if ($lines->sum('cents') !== $this->cents) {
            throw new Refused(409, 'The book does not tell who got this payout');
        }

        return $lines;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** One account paid a whole list of people. The unique index on payout makes sure a name is used only once. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /**
     * What the book says for the payer. received() finds the entries by this text and the one below,
     * so changing them would make the payouts we have already impossible to cancel.
     */
    public static function paidReason(string $payout): string
    {
        return "payout $payout";
    }

    /** What the book says for everybody in the list. */
    public static function receivedReason(string $payout, string $from): string
    {
        return "payout $payout from $from";
    }

    /**
     * Who got how much, one entry for each line. The list is kept only in the book.
     *
     * @return non-empty-list<Entry>
     */
    public function received(): array
    {
        // The database finds P-77 and p-77 for the same text, so the exact comparison is done here.
        $reason = self::paidReason($this->payout);
        $paid = Entry::where('account', $this->account)->where('reason', $reason)->where('cents', -$this->cents)
            ->orderBy('id')->get()->first(fn (Entry $entry) => $entry->reason === $reason);

        // The lines were written right after the payer's entry and add up to the total. Stopping there matters when
        // names contain " from ": "P from a" paid by b and "P" paid by "a from b" have the same text.
        $reason = self::receivedReason($this->payout, $this->account);
        $lines = [];
        $left = $this->cents;
        if ($paid) {
            foreach (Entry::where('reason', $reason)->where('id', '>', $paid->id)->where('cents', '>', 0)->orderBy('id')->get() as $entry) {
                if ($entry->reason !== $reason) {
                    continue;
                }
                $lines[] = $entry;
                $left -= $entry->cents;
                if ($left <= 0) {
                    break;
                }
            }
        }
        if ($left !== 0) {
            throw new RuntimeException("The book does not add up for payout $this->payout");
        }

        return $lines;
    }
}

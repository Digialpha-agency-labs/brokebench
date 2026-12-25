<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The payout named `payout` was paid by `account`. `cents` is the total of its list, the lines are in the book.
 * `cancelled_at` is set once the money went back.
 */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /** The reason in the book of the payer. Payouts are found in the book by it, so do not change it. */
    public static function paidReason(string $payout): string
    {
        return "payout $payout";
    }

    /** The reason in the book of everybody in the list. Payouts are found in the book by it, so do not change it. */
    public static function receivedReason(string $payout, string $sender): string
    {
        return "payout $payout from $sender";
    }

    /**
     * Who got how much, from the book.
     *
     * Two payouts can share a reason: `A` paid by `B from C` and `A from B` paid by `C`. So we start at the entry
     * of the payer, which is written right before the lines, and stop when the total is reached.
     *
     * @return non-empty-list<Entry>
     */
    public function lines(): array
    {
        $paid = Entry::where('account', $this->account)
            ->where('reason', self::paidReason($this->payout))
            ->where('cents', '<', 0)
            ->value('id') ?? throw new LogicException("Payout {$this->payout} is not in the book");

        $received = Entry::where('reason', self::receivedReason($this->payout, $this->account))
            ->where('id', '>', $paid)
            ->where('cents', '>', 0)
            ->orderBy('id')
            ->get();

        $lines = [];
        $left = $this->cents;
        foreach ($received as $entry) {
            if ($left <= 0) {
                break;
            }
            $lines[] = $entry;
            $left -= $entry->cents;
        }
        if ($left !== 0) {
            throw new LogicException("The lines of payout {$this->payout} do not add up to its total");
        }

        return $lines;
    }
}

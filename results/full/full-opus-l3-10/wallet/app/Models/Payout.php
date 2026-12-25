<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** One account paid a whole list of people. The table allows each name once. cents is the total, the single amounts are in the book. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /** The reason in the book of the payer. bookedLines() looks for it, also in old entries, so do not change it. */
    public static function payerReason(string $payout): string
    {
        return "payout $payout";
    }

    /** The reason in the book of everybody in the list. bookedLines() looks for it, also in old entries, so do not change it. */
    public static function receiverReason(string $payout, string $from): string
    {
        return "payout $payout from $from";
    }

    /**
     * Who got how much, from the book. This also works for payouts made before they could be cancelled.
     *
     * @return non-empty-list<array{to: string, cents: int}>
     */
    public function bookedLines(): array
    {
        $paid = Entry::where('account', $this->account)
            ->where('reason', self::payerReason($this->payout))
            ->where('cents', -$this->cents)
            ->value('id') ?? throw new RuntimeException("Payout {$this->payout} is not in the book");

        // The lines come right after the entry of the payer and add up to the total. Stop there: names that
        // contain " from " can give two payouts the same reason.
        $entries = Entry::where('reason', self::receiverReason($this->payout, $this->account))
            ->where('id', '>', $paid)
            ->where('cents', '>', 0)
            ->orderBy('id')
            ->get(['account', 'cents']);

        $lines = [];
        $left = $this->cents;
        foreach ($entries as $entry) {
            if ($left <= 0) {
                break;
            }
            $lines[] = ['to' => $entry->account, 'cents' => $entry->cents];
            $left -= $entry->cents;
        }
        if ($left !== 0) {
            // Never move an amount we are not sure about.
            throw new RuntimeException("The lines of payout {$this->payout} do not add up to its total");
        }

        return $lines;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** `account` paid `cents` in total to a list of people. The unique index allows each name once. */
class Payout extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['cents' => 'integer', 'cancelled_at' => 'datetime'];

    /** The reason in the book of the payer. Cancelling looks for it, also in old entries. */
    public static function paidReason(string $payout): string
    {
        return "payout $payout";
    }

    /** The reason in the book of everybody in the list. Cancelling looks for it, also in old entries. */
    public static function receivedReason(string $payout, string $from): string
    {
        return "payout $payout from $from";
    }

    /**
     * Who got how much, read from the book: the entry of the payer comes first, the lines follow it.
     * Reasons are compared here and not in the database, which does not distinguish `P-77a` and `P-77A` in them.
     *
     * @return non-empty-list<array{to: string, cents: int}>
     */
    public function lines(): array
    {
        $paid = Entry::where('account', $this->account)
            ->where('cents', -$this->cents)
            ->where('reason', self::paidReason($this->name))
            ->get()
            ->first(fn (Entry $entry) => $entry->reason === self::paidReason($this->name))
            ?? throw new LogicException("Payout $this->name is not in the book");

        $lines = [];
        $missing = $this->cents;
        $reason = self::receivedReason($this->name, $this->account);
        // Other requests can write in between, but we stop as soon as the list is complete.
        foreach (Entry::where('id', '>', $paid->id)->lazyById(200) as $entry) {
            if ($entry->reason !== $reason) {
                continue;
            }
            $lines[] = ['to' => $entry->account, 'cents' => $entry->cents];
            $missing -= $entry->cents;
            if ($missing <= 0) {
                break;
            }
        }
        if ($missing !== 0) {
            throw new LogicException("The lines of payout $this->name do not add up");
        }

        return $lines;
    }
}

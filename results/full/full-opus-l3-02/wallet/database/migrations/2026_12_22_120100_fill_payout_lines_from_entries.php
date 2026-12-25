<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Payouts made before there were payout lines can be cancelled too: who got what is read from the book.
 * The payer's entry "payout P-77" always comes first, then one entry "payout P-77 from ali" for each line.
 * The same text can belong to two payouts ("A" from "b from c", "A from b" from "c"), so the order and the total count as well.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Payouts whose lines are not complete yet, by the text that their lines have in the book.
            $open = [];

            foreach (DB::table('entries')->where('reason', 'like', 'payout %')->lazyById(1000) as $entry) {
                $cents = (int) $entry->cents;

                if ($cents < 0) {
                    $payout = DB::table('payouts')->where('payout', substr($entry->reason, strlen('payout ')))->first();
                    if ($payout && ! DB::table('payout_lines')->where('payout_id', $payout->id)->exists()) {
                        $open["$entry->reason from $entry->account"] = ['id' => $payout->id, 'left' => -$cents];
                    }

                    continue;
                }

                if (! isset($open[$entry->reason])) {
                    continue;
                }
                DB::table('payout_lines')->insert([
                    'payout_id' => $open[$entry->reason]['id'],
                    'account' => $entry->account,
                    'cents' => $cents,
                ]);
                $open[$entry->reason]['left'] -= $cents;
                if ($open[$entry->reason]['left'] <= 0) {
                    unset($open[$entry->reason]);
                }
            }
        });
    }
};

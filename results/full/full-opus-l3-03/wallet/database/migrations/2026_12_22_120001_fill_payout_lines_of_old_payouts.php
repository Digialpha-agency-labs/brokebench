<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Payouts from before payout_lines existed: who got what is only in the book, so copy it from there. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Payouts that have lines already were made by the new code while this migration runs.
            $payouts = DB::table('payouts')
                ->whereNotIn('id', DB::table('payout_lines')->select('payout_id'))
                ->get(['id', 'payout', 'account']);

            $ids = [];
            foreach ($payouts as $payout) {
                $ids["payout $payout->payout from $payout->account"] = $payout->id;
            }
            if ($ids === []) {
                return;
            }

            DB::table('entries')->where('reason', 'like', 'payout %')->where('cents', '>', 0)
                ->chunkById(1000, function ($entries) use ($ids) {
                    $lines = [];
                    foreach ($entries as $entry) {
                        if (isset($ids[$entry->reason])) {
                            $lines[] = ['payout_id' => $ids[$entry->reason], 'account' => $entry->account, 'cents' => $entry->cents];
                        }
                    }
                    DB::table('payout_lines')->insert($lines);
                });
        });
    }
};

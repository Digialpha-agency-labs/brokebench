<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Entry;
use Illuminate\Support\Facades\DB;

class FamilyBudget
{
    /** Call before anything else is read. Other members wait here until this request has committed. */
    public static function hold(string $name): ?object
    {
        $family = DB::table('family_members')->where('name', $name)->lockForUpdate()->value('family');

        return $family === null ? null : DB::table('families')->where('name', $family)->lockForUpdate()->first();
    }

    public static function check(?object $family, int $cents): void
    {
        if (! $family) {
            return;
        }
        $members = Account::whereIn('name', DB::table('family_members')->where('family', $family->name)->pluck('name'))->pluck('id');
        $spent = -(int) Entry::whereIn('account_id', $members)->whereIn('kind', ['withdrawal', 'purchase'])->where('created_at', '>=', now('UTC')->startOfDay())->sum('cents');
        if ($spent + $cents > $family->cents) {
            throw new Refused(409, 'More than what the family has left for today');
        }
    }
}

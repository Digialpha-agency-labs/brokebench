<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReferralController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** Write down who invited whom. The bonus is paid with the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // This lock must stay the first read: it holds back a deposit of the friend, and the reads after it see all earlier ones.
            $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare ids, not names: the database finds "Ali" and "ali" as the same account.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
                throw new Refused(409, 'This customer has put money in before');
            }
            if (! DB::table('referrals')->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
                throw new Refused(409, 'This customer was invited already');
            }
        });
    }
}

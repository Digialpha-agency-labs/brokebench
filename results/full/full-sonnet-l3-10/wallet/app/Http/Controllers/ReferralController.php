<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** Write down who invited whom. The bonus is paid with the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');
            // This lock must stay the first read: a deposit running now is then finished before we look for it.
            $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
            $inviter = $this->wallet->mustExist($inviterName);

            if ($friend->is($inviter)) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if ($friend->invited_by !== null) {
                throw new Refused(409, 'This customer has been invited already');
            }
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
                throw new Refused(409, 'This customer has put money in before');
            }
            $friend->update(['invited_by' => $inviter->name, 'bonus_due' => true]);
        });
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Models\Referral;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** Write down that one customer invited another. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Must stay the first read: a deposit running now locks this row, and we have to see it once it is done.
            $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
            $inviter = $this->wallet->mustExist($inviterName);

            // Ids, not names: the database treats "ali" and "Ali" as the same account.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'You cannot invite yourself');
            }
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was invited already');
            }
        });
    }
}

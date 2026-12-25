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

    /** Write down who invited a friend. The bonus is paid with the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Keep this locking read first: it waits for a running deposit of the friend, and the reads after it see that deposit.
            $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
            $inviter = $this->wallet->mustExist($inviterName);

            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Nobody can invite themselves');
            }
            if ($friend->invited_by !== null) {
                throw new Refused(409, 'This friend was already invited');
            }
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
                throw new Refused(409, 'This friend has put money in before');
            }
            $friend->update(['invited_by' => $inviter->id]);
        });
    }
}

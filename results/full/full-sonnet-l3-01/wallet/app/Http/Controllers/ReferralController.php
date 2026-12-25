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

    /** Write down who invited a customer. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // The lock makes a deposit or a second invitation of this friend wait until we are done.
            $friend = Account::where('name', $friendName)->lockForUpdate()->first() ?? throw new Refused(404, 'No such account');
            $inviter = $this->wallet->mustExist($inviterName);

            if ($friend->is($inviter)) {
                throw new Refused(409, 'Nobody can invite themselves');
            }
            if ($friend->invited_by !== null) {
                throw new Refused(409, 'This friend was invited already');
            }
            // A locking read, because a plain one may not see a deposit that has only just been committed.
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->sharedLock()->first() !== null) {
                throw new Refused(409, 'This friend has put money in before');
            }
            $friend->update(['invited_by' => $inviter->id]);
        });
    }
}

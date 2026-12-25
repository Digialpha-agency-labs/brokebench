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

    /** Write down who invited a friend. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friend = $this->wallet->mustExist($this->text($request, 'friend'));
            $inviter = $this->wallet->mustExist($this->text($request, 'invited_by'));
            if ($friend->is($inviter)) {
                throw new Refused(409, 'Nobody can invite themselves');
            }

            // A deposit changes this row too, so a first deposit cannot slip in between the check and the insert.
            Account::whereKey($friend->id)->lockForUpdate()->first();

            // A locking read, because a plain one could miss a deposit that was committed while we waited.
            if (Entry::where('account', $friend->name)->where('reason', 'deposit')->sharedLock()->first()) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'inviter_id' => $inviter->id, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was invited already');
            }
        });
    }
}

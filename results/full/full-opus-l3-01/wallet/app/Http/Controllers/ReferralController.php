<?php

namespace App\Http\Controllers;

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

    /** We write down who invited a friend. The bonus is paid by the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Deposits take the same lock, so the friend cannot put money in while we look.
            // It has to be the first read here: MySQL shows later reads the data as of the first plain one.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // The database decides what is the same name (`Ali` and `ali`), so compare accounts and not texts.
            if ($friend->is($inviter)) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if (Entry::where('account', $friend->name)->where('reason', WalletService::DEPOSIT)->exists()) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was already invited');
            }
        });
    }
}

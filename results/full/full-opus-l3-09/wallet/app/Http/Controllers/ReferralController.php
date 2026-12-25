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

    /** We write down who invited a customer. The bonus comes with the first deposit of the friend. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // The lock comes before any other read: a deposit of the friend is then either
            // finished and visible below, or waits until this referral is written down.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compared by id, because the database does not distinguish `Ali` and `ali`.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if (Entry::where('account', $friend->name)->where('reason', WalletService::DEPOSIT)->exists()) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend_id' => $friend->id, 'invited_by_id' => $inviter->id, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was already invited');
            }
        });
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Services\WalletService;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    /** Write down who invited whom. The bonus is paid later, with the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // The lock comes before any other read, so a deposit of the friend is either seen below or waits for us.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare what we have on file: the database accepts more than one spelling of a name.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if ($this->wallet->hasDeposited($friend->name)) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was already invited');
            }
        });
    }
}

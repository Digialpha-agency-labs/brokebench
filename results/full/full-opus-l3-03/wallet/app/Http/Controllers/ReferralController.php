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

    /** A customer brought a friend. The bonus follows with the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Lock the friend before any other read. A simultaneous deposit of the friend is then either
            // finished and visible to hasDeposited(), or waits and finds the referral.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare the accounts, not the texts: the database also finds "ali" when asked for "Ali".
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Nobody can invite themselves');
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

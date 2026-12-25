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

    /** We write down who invited a friend. The bonus comes with the first deposit of the friend. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // The lock comes before everything else, so a deposit of the friend is either completely
            // before us and we see it, or completely after us and it sees the referral.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare the accounts and not the text: for the database "Ali" and "ali" are the same account.
            if ($friend->is($inviter)) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if ($this->wallet->hasDeposited($friend)) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was already invited');
            }
        });
    }
}

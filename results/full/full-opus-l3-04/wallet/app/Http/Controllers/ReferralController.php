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

    /** We write down who invited a customer. The bonus is paid with the first deposit of the friend. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Lock first: a deposit of the friend at the same moment comes either before or after all of this.
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare the accounts and not the texts: for the database "Ali" and "ali" are the same account.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if ($this->wallet->hasDeposited($friend->name)) {
                throw new Refused(409, 'This friend has put money in before');
            }
            if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
                throw new Refused(409, 'This friend was invited already');
            }
        });
    }
}

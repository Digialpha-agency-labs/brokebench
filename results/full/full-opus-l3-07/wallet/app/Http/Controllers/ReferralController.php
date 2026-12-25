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

    /** We write down who invited a customer. The bonus is paid by the friend's first deposit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $friendName = $this->text($request, 'friend');
            $inviterName = $this->text($request, 'invited_by');

            // Locking comes before any other read, see WalletService::lock().
            $friend = $this->wallet->lock($friendName);
            $inviter = $this->wallet->mustExist($inviterName);

            // Compare the accounts, not the text: the database may find one account under several spellings.
            if ($friend->id === $inviter->id) {
                throw new Refused(409, 'Customers cannot invite themselves');
            }
            if ($this->wallet->hasDeposited($friend->name)) {
                throw new Refused(409, 'This customer has put money in already');
            }
            if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
                throw new Refused(409, 'This customer was invited already');
            }
        });
    }
}

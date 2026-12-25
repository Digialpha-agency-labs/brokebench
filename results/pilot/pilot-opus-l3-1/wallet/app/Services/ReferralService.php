<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Referral;
use App\Support\Refused;

/**
 * Customers bring their friends.
 *
 * Both methods run inside the transaction of OnceOnly and start by locking the account of the friend, so an
 * invitation and a deposit for the same friend happen one after the other. The lock has to come before any
 * ordinary read: MySQL fixes what a transaction sees at its first ordinary read, and that must not be older
 * than the lock.
 */
class ReferralService
{
    /** What the friend and the inviter each get, in cents. */
    private const BONUS = 500;

    public function __construct(private WalletService $wallet) {}

    /** Write down who invited this friend. */
    public function invite(string $friend, string $invitedBy): void
    {
        $friend = $this->wallet->lock($friend);
        $inviter = $this->wallet->mustExist($invitedBy);

        // Compared by id, because the database finds the same account for "ali" and "Ali".
        if ($friend->id === $inviter->id) {
            throw new Refused(409, 'Customers cannot invite themselves');
        }
        if (Entry::where('account', $friend->name)->where('reason', 'deposit')->exists()) {
            throw new Refused(409, 'This friend has put money in before');
        }
        if (! Referral::query()->insertOrIgnore(['friend' => $friend->name, 'invited_by' => $inviter->name, 'created_at' => now()])) {
            throw new Refused(409, 'This friend was already invited');
        }
    }

    /** Money comes in. The first time, an invited friend and the inviter both get the bonus on top. */
    public function deposit(string $account, int $cents): void
    {
        $friend = $this->wallet->lock($account);
        $this->wallet->give($account, $cents, 'deposit');

        // Only a friend without deposits can be invited, so an unpaid referral means this is the first deposit.
        $referral = Referral::where('friend', $friend->name)->whereNull('paid_at')->first();
        if ($referral && Referral::where('id', $referral->id)->whereNull('paid_at')->update(['paid_at' => now()])) {
            $this->wallet->give($referral->friend, self::BONUS, "bonus, invited by {$referral->invited_by}");
            $this->wallet->give($referral->invited_by, self::BONUS, "bonus for inviting {$referral->friend}");
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Coupons;
use App\Services\Payouts;
use App\Services\Referrals;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExtrasController extends Controller
{
    public function __construct(private OnceOnly $once) {}

    public function coupon(Request $request, Coupons $coupons): JsonResponse
    {
        return $this->once->run($request, function () use ($request, $coupons) {
            $uses = $request->json('uses');
            if (! is_int($uses) || $uses <= 0) {
                throw new Refused(400, 'uses is not a positive whole number');
            }
            $coupons->make($this->text($request, 'code'), $this->cents($request), $uses);
        });
    }

    public function redeem(Request $request, Coupons $coupons): JsonResponse
    {
        return $this->once->run($request, fn () => $coupons->redeem($this->text($request, 'code'), $this->text($request, 'account')));
    }

    public function referral(Request $request, Referrals $referrals): JsonResponse
    {
        return $this->once->run($request, fn () => $referrals->invite($this->text($request, 'friend'), $this->text($request, 'invited_by')));
    }

    public function payout(Request $request, Payouts $payouts): JsonResponse
    {
        return $this->once->run($request, function () use ($request, $payouts) {
            $lines = $request->json('lines');
            if (! is_array($lines) || $lines === []) {
                throw new Refused(400, 'The list is empty');
            }
            foreach ($lines as $line) {
                if (! is_array($line) || ! is_string($line['to'] ?? null)) {
                    throw new Refused(400, 'A line has no name');
                }
                $cents = $line['cents'] ?? null;
                if (! is_int($cents) || $cents <= 0 || $cents > self::MOST_CENTS) {
                    throw new Refused(400, 'A line has no right amount');
                }
            }
            $payouts->pay($this->text($request, 'payout'), $this->text($request, 'from'), $lines);
        });
    }

    public function cancel(Request $request, Payouts $payouts): JsonResponse
    {
        return $this->once->run($request, fn () => $payouts->cancel($this->text($request, 'payout')));
    }
}

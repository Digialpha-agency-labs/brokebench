<?php

namespace App\Http\Controllers;

use App\Services\ReferralService;
use App\Support\OnceOnly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(private ReferralService $referrals, private OnceOnly $once) {}

    /** Write down who invited whom. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $this->referrals->invite($this->text($request, 'friend'), $this->text($request, 'invited_by'));
        });
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\WalletService;
use App\Support\OnceOnly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(private WalletService $wallet, private OnceOnly $once) {}

    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $this->wallet->invite($this->text($request, 'friend'), $this->text($request, 'invited_by'));
        });
    }
}

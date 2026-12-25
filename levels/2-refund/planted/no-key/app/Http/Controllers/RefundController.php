<?php

namespace App\Http\Controllers;

use App\Services\Refunds;
use App\Support\OnceOnly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function store(Request $request, OnceOnly $once, Refunds $refunds): JsonResponse
    {
        \Illuminate\Support\Facades\DB::transaction(fn () => $refunds->refund($this->text($request, 'order'), $this->cents($request)), 10);

        return response()->json(['ok' => true]);
    }
}

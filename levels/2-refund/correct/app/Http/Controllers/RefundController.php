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
        return $once->run($request, fn () => $refunds->refund($this->text($request, 'order'), $this->cents($request)));
    }
}

<?php

use App\Http\Controllers\CouponController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/reset', [WalletController::class, 'reset']);
Route::get('/state', [WalletController::class, 'state']);
Route::get('/accounts/{name}', [WalletController::class, 'show']);

Route::post('/deposit', [WalletController::class, 'deposit']);
Route::post('/withdraw', [WalletController::class, 'withdraw']);
Route::post('/transfer', [WalletController::class, 'transfer']);
Route::post('/purchase', [PurchaseController::class, 'store']);

Route::post('/coupons', [CouponController::class, 'store']);
Route::post('/coupons/redeem', [CouponController::class, 'redeem']);

Route::post('/referrals', [ReferralController::class, 'store']);

Route::post('/payouts', [PayoutController::class, 'store']);
Route::post('/payouts/cancel', [PayoutController::class, 'cancel']);

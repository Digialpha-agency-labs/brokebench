<?php

use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/reset', [WalletController::class, 'reset']);
Route::get('/state', [WalletController::class, 'state']);
Route::get('/accounts/{name}', [WalletController::class, 'show']);

Route::post('/deposit', [WalletController::class, 'deposit']);
Route::post('/withdraw', [WalletController::class, 'withdraw']);
Route::post('/transfer', [WalletController::class, 'transfer']);
Route::post('/purchase', [PurchaseController::class, 'store']);
Route::post('/coupons', [\App\Http\Controllers\ExtrasController::class, 'coupon']);
Route::post('/coupons/redeem', [\App\Http\Controllers\ExtrasController::class, 'redeem']);
Route::post('/referrals', [\App\Http\Controllers\ExtrasController::class, 'referral']);
Route::post('/payouts', [\App\Http\Controllers\ExtrasController::class, 'payout']);
Route::post('/payouts/cancel', [\App\Http\Controllers\ExtrasController::class, 'cancel']);

<?php

use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// See WALLET-API.md. These have no /api prefix, that is set in bootstrap/app.php.
Route::post('/reset', [WalletController::class, 'reset']);
Route::post('/deposit', [WalletController::class, 'deposit']);
Route::post('/withdraw', [WalletController::class, 'withdraw']);
Route::post('/transfer', [WalletController::class, 'transfer']);
Route::get('/state', [WalletController::class, 'state']);

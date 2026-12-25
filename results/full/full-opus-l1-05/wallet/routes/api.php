<?php

use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Served without the /api prefix, see bootstrap/app.php. The contract is in WALLET-API.md.
Route::post('/reset', [WalletController::class, 'reset']);
Route::post('/deposit', [WalletController::class, 'deposit']);
Route::post('/withdraw', [WalletController::class, 'withdraw']);
Route::post('/transfer', [WalletController::class, 'transfer']);
Route::get('/state', [WalletController::class, 'state']);

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names are binary so that "ali", "Ali" and "ali " are different accounts;
        // the default MySQL collation would treat some of them as equal.
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->binary('name', 255)->primary();
            $table->unsignedBigInteger('balance');
        });

        // One row per idempotency key, with its answer. For accepted requests
        // the row also records the movement, so this is the wallet's history.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->binary('from_account', 255)->nullable();
            $table->binary('to_account', 255)->nullable();
            $table->unsignedBigInteger('cents')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }
};

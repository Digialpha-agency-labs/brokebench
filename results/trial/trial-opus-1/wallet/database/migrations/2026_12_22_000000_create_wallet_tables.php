<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names are binary, so that "ali", "Ali" and "ali " are three different
        // accounts. The default collation would treat some of them as one.
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->binary('name', 255)->primary();
            $table->unsignedBigInteger('cents');
        });

        // One row per idempotency key, with the answer that was given.
        // The last three columns are only filled when money really moved.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->binary('from_account', 255)->nullable();
            $table->binary('to_account', 255)->nullable();
            $table->unsignedBigInteger('cents')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }
};

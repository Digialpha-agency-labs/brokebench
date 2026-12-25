<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            // The wallet relies on transactions and row locks.
            $table->engine('InnoDB');

            // Binary, so that "ali", "Ali", "alí" and "ali " are four different
            // accounts. The default collation would treat some of them as one.
            $table->binary('name', 255)->primary();

            // Unsigned: the database itself refuses a balance below zero.
            $table->unsignedBigInteger('balance');
        });

        // One row per Idempotency-Key, with the answer it got. Rows must be
        // kept: deleting one allows its request to be carried out again.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->engine('InnoDB');

            // SHA-256 hashes, so that keys of any length compare exactly.
            $table->char('key_hash', 64)->primary();
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status');

            // What moved. Only filled in for accepted requests.
            $table->string('operation', 20);
            $table->binary('from_account', 255)->nullable();
            $table->binary('to_account', 255)->nullable();
            $table->unsignedBigInteger('cents')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }
};

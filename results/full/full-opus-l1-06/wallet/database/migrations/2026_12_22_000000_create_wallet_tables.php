<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The default collation treats "ali", "Ali" and "ali " as the same name.
        // Account names must match exactly, so MySQL gets a binary, no-pad one.
        $exact = Schema::getConnection()->getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : null;

        Schema::create('wallet_accounts', function (Blueprint $table) use ($exact) {
            $table->string('name')->collation($exact)->primary();
            // Unsigned: the database itself also refuses to go below zero.
            $table->unsignedBigInteger('balance_cents');
        });

        // One row per idempotency key: the request it belongs to and its answer.
        Schema::create('wallet_requests', function (Blueprint $table) use ($exact) {
            $table->id();
            $table->char('key_hash', 64)->unique();
            $table->char('request_hash', 64);
            $table->string('action', 20);
            $table->unsignedSmallInteger('status');
            // What moved. Only filled in when the request was accepted.
            $table->string('from_account')->collation($exact)->nullable();
            $table->string('to_account')->collation($exact)->nullable();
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

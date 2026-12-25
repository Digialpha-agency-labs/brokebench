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
            // Binary, because the default collation treats "ali", "Ali" and "ali " as the same name.
            $table->binary('name', 255)->primary();
            // Unsigned: the database itself also refuses a balance below zero.
            $table->unsignedBigInteger('balance');
        });

        // One row per idempotency key: what was asked and what we answered.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->longText('request');
            $table->unsignedSmallInteger('status')->nullable();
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

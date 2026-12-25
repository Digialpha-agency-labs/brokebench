<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            // Binary, so "ali", "Ali" and "ali " stay different accounts.
            $table->binary('name', length: 255)->primary();
            $table->unsignedBigInteger('balance');
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            // Hashes, so keys of any length are compared exactly.
            $table->char('key_hash', 64)->primary();
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('accounts');
    }
};

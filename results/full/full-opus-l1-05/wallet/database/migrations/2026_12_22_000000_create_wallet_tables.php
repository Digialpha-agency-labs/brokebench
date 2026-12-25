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
            // Binary, because the default collation treats "ali", "Ali" and "alí" as one name.
            $table->binary('name', length: 255)->primary();
            $table->unsignedBigInteger('balance');
        });

        Schema::create('wallet_requests', function (Blueprint $table) {
            // SHA-256 of the Idempotency-Key, so keys of any length are compared exactly.
            $table->char('key_hash', 64)->primary();
            $table->char('request_hash', 64);
            // Only empty inside the transaction that is still working on the request.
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names and keys are binary so that "ali", "Ali" and "ali " stay different.
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->binary('name', length: 255)->primary();
            $table->unsignedBigInteger('cents');
        });

        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->binary('idempotency_key', length: 255)->primary();
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }
};

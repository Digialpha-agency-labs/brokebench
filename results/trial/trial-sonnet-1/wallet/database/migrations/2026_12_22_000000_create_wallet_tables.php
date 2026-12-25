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
            $table->unsignedBigInteger('balance');
        });

        Schema::create('wallet_keys', function (Blueprint $table) {
            $table->binary('key', length: 255)->primary();
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_keys');
        Schema::dropIfExists('wallet_accounts');
    }
};

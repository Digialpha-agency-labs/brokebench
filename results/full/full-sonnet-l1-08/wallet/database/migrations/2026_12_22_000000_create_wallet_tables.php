<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->engine('InnoDB');
            // Binary, so that "ali", "Ali" and "ali " stay different accounts.
            $table->binary('name', length: 255)->primary();
            $table->unsignedBigInteger('balance');
        });

        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->char('key_hash', 64)->primary();
            $table->char('request_hash', 64);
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The default MySQL collation treats "ali", "Ali" and "alí" as the same
        // name. Accounts must match exactly, trailing spaces included.
        $exact = Schema::getConnection()->getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : null;

        Schema::create('wallet_accounts', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');

            $name = $table->string('name', 255)->primary();

            if ($exact !== null) {
                $name->collation($exact);
            }

            // Unsigned: the database itself also refuses to go below zero.
            $table->unsignedBigInteger('balance');
        });

        // One row per idempotency key. The rows with status 200 are the ledger:
        // together they add up to the balances.
        Schema::create('wallet_requests', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');

            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
            $table->string('operation', 16);
            $table->unsignedSmallInteger('status')->nullable();

            // Filled in for accepted requests only.
            $from = $table->string('from_account', 255)->nullable();
            $to = $table->string('to_account', 255)->nullable();

            if ($exact !== null) {
                $from->collation($exact);
                $to->collation($exact);
            }

            $table->unsignedBigInteger('cents')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }
};

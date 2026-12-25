<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The default collation treats "ali", "Ali" and "alí" as the same name.
        // Account names must match byte for byte, trailing spaces included.
        $exact = fn ($column) => DB::getDriverName() === 'mysql'
            ? $column->collation('utf8mb4_0900_bin')
            : $column;

        Schema::create('wallet_accounts', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB'); // row locks and transactions are essential here
            $exact($table->string('name'))->primary();
            $table->unsignedBigInteger('balance'); // cents; the database refuses anything below zero
        });

        // One row per idempotency key: the request it belongs to and its answer.
        // For accepted requests it also records what moved.
        Schema::create('wallet_requests', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');
            $table->char('key_hash', 64)->primary(); // sha256 of the Idempotency-Key
            $table->char('fingerprint', 64); // sha256 of the operation and its body
            $table->string('operation', 20);
            $table->unsignedSmallInteger('status');
            $exact($table->string('from_account'))->nullable();
            $exact($table->string('to_account'))->nullable();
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

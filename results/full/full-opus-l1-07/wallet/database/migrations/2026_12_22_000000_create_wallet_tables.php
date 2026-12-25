<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The default collation treats "ali", "Ali" and "alí" as the same name.
        // Account names must match exactly. (The tests run on SQLite, which
        // compares exactly by default and does not know this collation.)
        $exact = DB::connection()->getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : null;

        Schema::create('wallet_accounts', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');
            $table->string('name')->collation($exact)->primary();
            // Unsigned: the database itself refuses a balance below zero.
            $table->unsignedBigInteger('cents')->default(0);
        });

        // One row per idempotency key, with the answer that was given.
        // The rows with status 200 are the full history of money movements.
        Schema::create('wallet_requests', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');
            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
            $table->string('operation', 16);
            $table->string('from_account')->collation($exact)->nullable();
            $table->string('to_account')->collation($exact)->nullable();
            $table->unsignedBigInteger('cents')->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('answer')->nullable();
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

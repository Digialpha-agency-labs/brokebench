<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $this->accountName($table, 'name')->primary();
            // Unsigned: the database itself refuses a balance below zero.
            $table->unsignedBigInteger('balance');
        });

        // One row per idempotency key, with the answer that was given.
        // from_account, to_account and cents are only filled in when money
        // moved, so these rows are also the history behind every balance.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $this->accountName($table, 'from_account')->nullable()->index();
            $this->accountName($table, 'to_account')->nullable()->index();
            $table->unsignedBigInteger('cents')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_accounts');
    }

    /**
     * The default collation treats "ali", "Ali" and "ali " as equal. Account
     * names must match exactly, or money ends up with the wrong person.
     */
    private function accountName(Blueprint $table, string $column): ColumnDefinition
    {
        $definition = $table->string($column, 255);

        return DB::getDriverName() === 'mysql'
            ? $definition->collation('utf8mb4_0900_bin')
            : $definition;
    }
};

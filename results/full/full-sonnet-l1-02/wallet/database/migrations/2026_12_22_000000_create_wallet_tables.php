<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mysql = Schema::getConnection()->getDriverName() === 'mysql';

        Schema::create('accounts', function (Blueprint $table) use ($mysql) {
            $name = $table->string('name', 191);

            // The default collation would treat "ali", "Ali" and "alí" as one account.
            if ($mysql) {
                $name->collation('utf8mb4_0900_bin');
            }

            $name->primary();
            $table->unsignedBigInteger('balance');
        });

        // Rows must never be pruned: a forgotten key would move money a second time.
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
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

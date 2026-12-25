<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names must match exactly. The default collation would treat "ali",
        // "Ali" and "ali " as one and the same account.
        $exact = DB::getDriverName() === 'mysql' ? 'utf8mb4_0900_bin' : null;

        Schema::create('wallet_accounts', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');

            $name = $table->string('name')->primary();

            if ($exact !== null) {
                $name->collation($exact);
            }

            // Unsigned: the database itself also refuses to go below zero.
            $table->unsignedBigInteger('balance')->default(0);
        });

        Schema::create('wallet_requests', function (Blueprint $table) use ($exact) {
            $table->engine('InnoDB');

            // SHA-256 of the Idempotency-Key, so any key fits and compares exactly.
            $table->char('key_hash', 64)->primary();
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('status')->nullable();

            // What moved. Only filled in for accepted requests.
            $from = $table->string('from_account')->nullable();
            $to = $table->string('to_account')->nullable();

            if ($exact !== null) {
                $from->collation($exact);
                $to->collation($exact);
            }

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

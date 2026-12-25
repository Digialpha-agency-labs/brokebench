<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $payout = $table->string('payout', 100)->unique();
            // Compare names exactly: by default MySQL takes "P-77a" and "P-77A" for the same name.
            // SQLite, which the tests use, compares exactly already and does not know this collation.
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $payout->collation('utf8mb4_bin');
            }
            $table->string('account', 100);
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });
    }
};

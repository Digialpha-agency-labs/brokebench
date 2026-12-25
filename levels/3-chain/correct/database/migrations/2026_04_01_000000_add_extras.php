<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names, codes and keys are compared byte by byte. MySQL's default takes ali and ALI for the same.
        Schema::create('coupons', function (Blueprint $table) {
            $table->string('code', 100)->collation('utf8mb4_0900_bin')->primary();
            $table->bigInteger('cents');
            $table->bigInteger('uses');
        });
        Schema::create('redemptions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->collation('utf8mb4_0900_bin')->index();
            $table->string('account', 100)->collation('utf8mb4_0900_bin');
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->string('friend', 100)->collation('utf8mb4_0900_bin')->primary();
            $table->string('invited_by', 100)->collation('utf8mb4_0900_bin');
            $table->boolean('paid')->default(false);
        });
        Schema::create('payouts', function (Blueprint $table) {
            $table->string('name', 100)->collation('utf8mb4_0900_bin')->primary();
            $table->string('from', 100)->collation('utf8mb4_0900_bin');
            $table->text('lines');
            $table->boolean('cancelled')->default(false);
        });
    }
};

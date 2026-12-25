<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->string('code', 100)->primary();
            $table->bigInteger('cents');
            $table->bigInteger('uses');
        });
        Schema::create('redemptions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->index();
            $table->string('account', 100);
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->string('friend', 100)->primary();
            $table->string('invited_by', 100);
            $table->boolean('paid')->default(false);
        });
        Schema::create('payouts', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->string('from', 100);
            $table->text('lines');
            $table->boolean('cancelled')->default(false);
        });
    }
};

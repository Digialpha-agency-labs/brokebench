<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->bigInteger('cents');
            $table->unsignedBigInteger('uses');
            $table->unsignedBigInteger('used')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('account_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['coupon_id', 'account_id']);
        });
    }
};

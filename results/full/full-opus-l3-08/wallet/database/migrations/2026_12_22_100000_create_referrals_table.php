<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('friend_id')->unique();
            $table->unsignedBigInteger('invited_by_id');
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
};

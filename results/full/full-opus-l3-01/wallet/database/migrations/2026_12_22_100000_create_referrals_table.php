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
            $table->string('friend', 100)->unique();
            $table->string('invited_by', 100);
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
};

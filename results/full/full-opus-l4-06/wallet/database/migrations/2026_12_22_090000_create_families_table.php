<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->index();
        });
    }
};

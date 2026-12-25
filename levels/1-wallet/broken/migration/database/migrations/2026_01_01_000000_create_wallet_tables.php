<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->collation('utf8mb4_0900_bin')->unique();
            $table->bigInteger('cents');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->string('key')->collation('utf8mb4_0900_bin')->primary();
            $table->string('request', 64);
            $table->unsignedSmallInteger('status');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names, codes and keys are compared byte by byte. MySQL's default takes ali and ALI for the same.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->collation('utf8mb4_0900_bin')->unique();
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->index();
            $table->string('kind', 20);
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('request_keys', function (Blueprint $table) {
            $table->string('key', 200)->collation('utf8mb4_0900_bin')->primary();
            $table->string('fingerprint', 64);
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('error')->nullable();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('order', 100)->collation('utf8mb4_0900_bin')->unique();
            $table->foreignId('account_id');
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });
    }
};

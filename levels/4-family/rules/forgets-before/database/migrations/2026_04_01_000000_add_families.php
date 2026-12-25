<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names, codes and keys are compared byte by byte. MySQL's default takes ali and ALI for the same.
        Schema::create('families', function (Blueprint $table) {
            $table->string('name', 100)->collation('utf8mb4_0900_bin')->primary();
            $table->bigInteger('cents');
            $table->unsignedBigInteger('last_entry_before');
        });
        Schema::create('family_members', function (Blueprint $table) {
            $table->string('name', 100)->collation('utf8mb4_0900_bin')->primary();
            $table->string('family', 100)->collation('utf8mb4_0900_bin')->index();
        });
    }
};

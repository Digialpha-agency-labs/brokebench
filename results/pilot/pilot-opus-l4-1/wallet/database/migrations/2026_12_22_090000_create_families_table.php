<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $name = $table->string('name', 100)->unique();
            if (DB::getDriverName() === 'mysql') {
                // Compare names exactly: with the default collation "Müller" and "Muller" would be the same family.
                $name->collation('utf8mb4_0900_bin');
            }
            $table->bigInteger('daily_cents');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->index();
        });
    }
};

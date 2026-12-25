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
                // The default collation takes "Müller" and "Muller" for the same name.
                $name->collation('utf8mb4_0900_bin');
            }
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('family_id')->nullable()->index();
        });
    }
};

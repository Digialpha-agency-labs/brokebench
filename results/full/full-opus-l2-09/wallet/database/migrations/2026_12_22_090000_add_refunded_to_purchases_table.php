<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Orders paid before today start with nothing refunded.
        Schema::table('purchases', function (Blueprint $table) {
            $table->bigInteger('refunded')->default(0);
        });
    }
};

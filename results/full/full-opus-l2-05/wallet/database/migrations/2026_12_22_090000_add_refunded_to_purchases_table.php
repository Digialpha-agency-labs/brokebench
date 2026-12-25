<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            // How much of the order was already given back. Orders paid before today start at 0.
            $table->bigInteger('refunded')->default(0);
        });
    }
};

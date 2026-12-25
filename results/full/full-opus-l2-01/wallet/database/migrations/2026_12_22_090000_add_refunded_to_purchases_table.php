<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            // How much of the order has been paid back so far. Never more than cents.
            $table->bigInteger('refunded')->default(0);
        });
    }
};

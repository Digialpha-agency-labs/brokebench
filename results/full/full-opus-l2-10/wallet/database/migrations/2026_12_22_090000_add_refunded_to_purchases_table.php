<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How many cents of the order went back to the customer so far. Orders paid before today start at 0.
        Schema::table('purchases', function (Blueprint $table) {
            $table->bigInteger('refunded')->default(0);
        });
    }
};

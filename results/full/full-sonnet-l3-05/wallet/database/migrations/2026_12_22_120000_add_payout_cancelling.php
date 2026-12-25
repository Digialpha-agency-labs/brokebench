<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
        });

        // Cancelling finds who got a payout by the reason in the book.
        Schema::table('entries', function (Blueprint $table) {
            $table->index('reason');
        });
    }
};

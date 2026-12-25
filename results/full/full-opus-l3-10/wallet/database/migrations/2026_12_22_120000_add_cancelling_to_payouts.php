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

        // To cancel a payout we look up its lines in the book by their reason.
        Schema::table('entries', function (Blueprint $table) {
            $table->index('reason');
        });
    }
};

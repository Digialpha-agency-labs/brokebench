<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            // Who got how much. Empty for payouts from before this migration, see PayoutController::linesFromTheBook().
            $table->json('lines')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });
    }
};

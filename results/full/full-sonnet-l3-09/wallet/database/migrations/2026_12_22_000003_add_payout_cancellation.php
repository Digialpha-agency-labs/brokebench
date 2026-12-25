<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            // Stays null for payouts made before this column; their lines are only in the entries.
            $table->json('lines')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });
    }
};

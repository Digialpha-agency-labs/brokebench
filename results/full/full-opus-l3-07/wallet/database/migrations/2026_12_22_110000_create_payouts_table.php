<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            // Binary, so that only exactly the same name counts as used. Text columns take P-77a and P-77A for one name.
            $table->binary('payout', 100)->unique();
            $table->string('account', 100);
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });
    }
};

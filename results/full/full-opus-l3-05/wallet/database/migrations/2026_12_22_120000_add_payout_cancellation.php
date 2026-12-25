<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Payouts from before this table have no lines here, see Payout::whoGotWhat().
        Schema::create('payout_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payout_id')->index();
            $table->string('account', 100);
            $table->bigInteger('cents');
        });

        Schema::table('payouts', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
        });
    }
};

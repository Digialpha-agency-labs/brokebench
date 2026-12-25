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
            // Binary, so only exactly the same name counts as used: `P-77a` and `P-77A` are two payouts.
            $table->binary('name', 100)->unique();
            $table->string('account', 100);
            $table->bigInteger('cents');
            $table->timestamp('created_at')->nullable();
        });
    }
};

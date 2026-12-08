<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('wallet_id');
            $table->uuid('ai_job_id')->unique();
            $table->integer('held_amount');
            $table->string('status', 20)->default('holding');
            $table->dateTime('expires_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('wallet_id')->references('id')->on('credit_wallets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservations');
    }
};

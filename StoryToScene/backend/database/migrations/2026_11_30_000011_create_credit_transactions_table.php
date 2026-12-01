<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('wallet_id');
            $table->bigInteger('credit_purchase_id')->nullable();
            $table->string('type', 20);
            $table->integer('usable_credits_change');
            $table->integer('held_credits_change');
            $table->integer('usable_credits_after');
            $table->integer('held_credits_after');
            $table->string('unique_key', 100)->unique();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('wallet_id')->references('id')->on('credit_wallets');
            $table->foreign('credit_purchase_id')->references('id')->on('credit_purchases');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};

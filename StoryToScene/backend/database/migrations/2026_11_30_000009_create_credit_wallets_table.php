<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_wallets', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id')->unique();
            $table->bigInteger('usable_credits')->default(0);
            $table->bigInteger('held_credits')->default(0);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));
            $table->dateTime('updated_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_wallets');
    }
};

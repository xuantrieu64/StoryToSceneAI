<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->uuid('id')->default(DB::raw('NEWSEQUENTIALID()'))->primary();
            $table->bigInteger('wallet_id');
            $table->bigInteger('shot_video_id')->nullable();
            $table->integer('held_amount');
            $table->string('status', 20)->default('holding');
            $table->dateTime('expires_at', 7);
            $table->dateTime('finished_at', 7)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('wallet_id')->references('id')->on('credit_wallets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservations');
    }
};

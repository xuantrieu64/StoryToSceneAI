<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_quotas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedInteger('current_plan_id');
            $table->date('cycle_start_date');
            $table->date('cycle_end_date');
            $table->integer('used_ai_chats')->default(0);
            $table->integer('used_voice_chars')->default(0);
            $table->integer('used_std_images_today')->default(0);
            $table->integer('used_prem_images_today')->default(0);
            $table->date('last_daily_reset');
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('current_plan_id')->references('id')->on('plans');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_quotas');
    }
};

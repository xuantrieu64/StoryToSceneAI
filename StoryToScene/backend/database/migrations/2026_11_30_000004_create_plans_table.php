<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->decimal('price_vnd', 12, 2)->default(0);
            $table->integer('duration_days')->default(30);
            $table->integer('max_active_projects')->default(1);
            $table->integer('max_story_words')->default(10000);
            $table->integer('max_ai_chats_per_cycle')->default(10);
            $table->integer('daily_std_images_limit')->default(0);
            $table->integer('daily_prem_images_limit')->default(0);
            $table->integer('monthly_voice_chars_limit')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};

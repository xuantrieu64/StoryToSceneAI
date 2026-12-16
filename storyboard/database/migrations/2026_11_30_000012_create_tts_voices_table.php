<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tts_voices', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider_voice_id', 100)->unique();
            $table->string('label', 100);
            $table->string('gender', 20)->nullable();
            $table->string('language', 20)->default('vi');
            $table->string('preview_url', 500)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tts_voices');
    }
};

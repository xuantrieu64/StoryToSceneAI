<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_audios', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shot_id');
            $table->string('audio_url', 500);
            $table->string('cloudinary_public_id', 255);
            $table->unsignedInteger('tts_voice_id');
            $table->string('speed_rate', 10)->default('normal');
            $table->char('source_text_hash', 64);
            $table->integer('char_count');
            $table->decimal('audio_duration_seconds', 8, 2);
            $table->uuid('ai_job_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('tts_voice_id')->references('id')->on('tts_voices');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_audios');
    }
};

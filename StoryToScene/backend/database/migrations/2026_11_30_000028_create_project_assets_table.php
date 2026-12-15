<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('asset_type', 20);
            $table->string('name', 100);
            $table->string('role_type', 30)->nullable();
            $table->longText('description')->nullable();
            $table->longText('visual_prompt')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('approved_image_id')->nullable();
            $table->json('lock_metadata_json')->nullable();
            $table->unsignedInteger('tts_voice_id')->nullable();
            $table->string('voice_speed', 10)->default('normal');
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('projects');
            $table->foreign('tts_voice_id')->references('id')->on('tts_voices');
            $table->unique(['project_id', 'asset_type', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_assets');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {

            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->string('project_type', 20)->default('Novel');
            $table->string('title', 255);
            $table->string('genre', 255);
            $table->unsignedInteger('visual_style_id');
            $table->unsignedInteger('storytelling_style_id');
            $table->string('target_language', 10)->default('vi');
            $table->string('aspect_ratio', 10)->default('16:9');
            $table->longText('summary')->nullable();
            $table->string('logline', 500)->nullable();
            $table->integer('word_count')->default(0);
            $table->unsignedInteger('narrator_tts_voice_id')->nullable();
            $table->string('narrator_voice_speed', 10)->default('normal');
            $table->string('cover_image_url', 500)->nullable();
            $table->string('status', 20)->default('draft');

            $table->softDeletes();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('visual_style_id')->references('id')->on('visual_styles');
            $table->foreign('storytelling_style_id')->references('id')->on('storytelling_styles');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};

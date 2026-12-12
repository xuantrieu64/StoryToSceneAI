<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('project_type', 50)->default('Novel');
            $table->string('title', 255);
            $table->unsignedInteger('genre_id');
            $table->unsignedInteger('visual_style_id');
            $table->unsignedInteger('storytelling_style_id');
            $table->string('target_language', 20)->default('vi');
            $table->string('aspect_ratio', 10)->default('16:9');
            $table->longText('original_story_text')->nullable();
            $table->longText('summary')->nullable();
            $table->integer('word_count')->default(0);
            $table->string('status', 20)->default('draft');
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('genre_id')->references('id')->on('genres');
            $table->foreign('visual_style_id')->references('id')->on('visual_styles');
            $table->foreign('storytelling_style_id')->references('id')->on('storytelling_styles');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};

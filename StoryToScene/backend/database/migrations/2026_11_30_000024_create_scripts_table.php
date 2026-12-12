<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->integer('episode_number');
            $table->string('title', 255);
            $table->string('format_style', 50)->default('short_film');
            $table->string('scene_heading', 255)->nullable();
            $table->unsignedBigInteger('current_active_version_id')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent();

            $table->foreign('project_id')->references('id')->on('projects');
            $table->foreign('chapter_id')->references('id')->on('chapters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scripts');
    }
};

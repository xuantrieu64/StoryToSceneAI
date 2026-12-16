<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('episode_id')->nullable();
            $table->integer('chapter_number');
            $table->string('section_type', 30)->default('main');
            $table->string('title', 255)->nullable();
            $table->longText('content');
            $table->longText('summary')->nullable();
            $table->integer('word_count')->default(0);
            $table->dateTime('events_analyzed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'chapter_number']);
            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chapters');
    }
};

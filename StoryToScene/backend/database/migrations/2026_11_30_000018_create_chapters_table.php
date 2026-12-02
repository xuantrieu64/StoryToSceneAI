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
            $table->integer('episode_number')->default(1);
            $table->integer('chapter_number');
            $table->string('title', 255)->nullable();
            $table->longText('content');
            $table->longText('summary')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chapters');
    }
};

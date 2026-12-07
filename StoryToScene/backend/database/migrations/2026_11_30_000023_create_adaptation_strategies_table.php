<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adaptation_strategies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->unique();
            $table->integer('target_episode_count')->nullable();
            $table->integer('episode_min_seconds')->nullable();
            $table->integer('episode_max_seconds')->nullable();
            $table->longText('pacing')->nullable();
            $table->longText('narrative_voice')->nullable();
            $table->longText('retained_elements')->nullable();
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adaptation_strategies');
    }
};

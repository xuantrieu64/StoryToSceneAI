<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storyboards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('episode_id')->unique();
            $table->unsignedBigInteger('script_version_id');
            $table->integer('total_scenes')->default(0);
            $table->integer('total_shots')->default(0);
            $table->decimal('total_duration_seconds', 10, 2)->default(0);
            $table->json('director_plan_json')->nullable();
            $table->dateTime('generated_at')->nullable();
            $table->timestamps();

            $table->foreign('episode_id')->references('id')->on('episodes');
            $table->foreign('script_version_id')->references('id')->on('script_versions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storyboards');
    }
};

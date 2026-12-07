<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('episodes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->integer('episode_number');
            $table->string('title', 255);
            $table->longText('plot_twist')->nullable();
            $table->longText('cliffhanger')->nullable();
            $table->unsignedBigInteger('active_script_version_id')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'episode_number']);
            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episodes');
    }
};

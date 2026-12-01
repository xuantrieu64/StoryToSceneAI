<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id');
            $table->bigInteger('chapter_id')->nullable();
            $table->integer('episode_number');
            $table->string('title', 255);
            $table->string('format_style', 50)->default('short_film');
            $table->string('scene_heading', 255)->nullable();
            $table->bigInteger('current_active_version_id')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));
            $table->dateTime('updated_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('project_id')->references('id')->on('projects');
            $table->foreign('chapter_id')->references('id')->on('chapters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scripts');
    }
};

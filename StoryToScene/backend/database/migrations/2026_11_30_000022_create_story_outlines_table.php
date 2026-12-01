<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_outlines', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id');
            $table->integer('episode_number');
            $table->longText('plot_twist')->nullable();
            $table->longText('cliffhanger')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_outlines');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adaptation_strategies', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id')->unique();
            $table->string('aspect_ratio', 10)->nullable();
            $table->string('pacing', 100)->nullable();
            $table->string('narrative_voice', 100)->nullable();
            $table->longText('retained_elements')->nullable();

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adaptation_strategies');
    }
};

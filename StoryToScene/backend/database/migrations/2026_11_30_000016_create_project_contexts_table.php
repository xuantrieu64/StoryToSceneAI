<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_contexts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->unique();
            $table->string('era', 255)->nullable();
            $table->string('people', 500)->nullable();
            $table->string('place', 500)->nullable();
            $table->string('costume', 500)->nullable();
            $table->string('architecture', 500)->nullable();
            $table->string('signage_text', 255)->nullable();
            $table->string('life_details', 500)->nullable();
            $table->longText('negative_prompt')->nullable();
            $table->dateTime('updated_at', 6)->useCurrent();

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_contexts');
    }
};

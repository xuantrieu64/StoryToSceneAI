<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained('projects');
            $table->string('source_type', 10);
            $table->string('file_name', 255)->nullable();
            $table->longText('raw_content');
            $table->integer('word_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_sources');
    }
};

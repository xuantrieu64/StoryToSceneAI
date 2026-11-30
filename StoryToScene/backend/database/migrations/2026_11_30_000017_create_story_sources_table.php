<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_sources', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id');
            $table->string('file_name', 255)->nullable();
            $table->longText('raw_content');
            $table->integer('word_count')->default(0);
            $table->dateTime('uploaded_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_sources');
    }
};

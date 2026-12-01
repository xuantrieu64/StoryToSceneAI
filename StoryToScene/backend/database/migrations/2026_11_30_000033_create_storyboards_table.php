<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storyboards', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('script_version_id');
            $table->bigInteger('chapter_id')->nullable();
            $table->bigInteger('event_id')->nullable();
            $table->string('title', 255);
            $table->integer('total_scenes')->default(0);
            $table->integer('total_shots')->default(0);
            $table->decimal('total_duration_seconds', 10, 2)->default(0);
            $table->boolean('is_outdated')->default(false);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('script_version_id')->references('id')->on('script_versions');
            $table->foreign('chapter_id')->references('id')->on('chapters');
            $table->foreign('event_id')->references('id')->on('events');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storyboards');
    }
};

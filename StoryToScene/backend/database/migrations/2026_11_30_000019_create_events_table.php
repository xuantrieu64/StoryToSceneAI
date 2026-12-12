<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('chapter_id');
            $table->integer('event_order');
            $table->longText('description');
            $table->string('location_setting', 255)->nullable();
            $table->json('characters_json')->nullable();
            $table->string('hook_level', 20)->nullable();
            $table->string('hook_note', 255)->nullable();
            $table->string('pacing', 20)->nullable();
            $table->integer('estimated_seconds')->nullable();
            $table->json('tags_json')->nullable();
            $table->timestamps();

            $table->unique(['chapter_id', 'event_order']);
            $table->foreign('chapter_id')->references('id')->on('chapters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

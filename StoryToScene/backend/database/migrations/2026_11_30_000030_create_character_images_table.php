<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('character_id');
            $table->string('image_url', 500);
            $table->boolean('is_approved')->default(false);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('character_id')->references('id')->on('characters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_images');
    }
};

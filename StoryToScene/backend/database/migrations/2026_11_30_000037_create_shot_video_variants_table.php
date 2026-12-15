<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_video_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shot_id');
            $table->unsignedBigInteger('source_image_variant_id')->nullable();
            $table->string('video_url', 500);
            $table->string('cloudinary_public_id', 255);
            $table->longText('motion_prompt_used')->nullable();
            $table->decimal('duration_seconds', 5, 2);
            $table->integer('credits_consumed')->default(1);
            $table->uuid('ai_job_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('shot_id')->references('id')->on('shots');
            $table->foreign('source_image_variant_id')->references('id')->on('shot_image_variants');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_video_variants');
    }
};

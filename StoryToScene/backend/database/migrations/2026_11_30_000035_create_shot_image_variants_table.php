<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_image_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shot_id');
            $table->string('image_url', 500);
            $table->string('cloudinary_public_id', 255);
            $table->longText('prompt_used');
            $table->string('tier', 10);
            $table->json('reference_image_ids_json')->nullable();
            $table->uuid('ai_job_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('shot_id')->references('id')->on('shots');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_image_variants');
    }
};

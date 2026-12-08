<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_asset_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asset_id');
            $table->integer('version_number');
            $table->string('image_url', 500);
            $table->string('cloudinary_public_id', 255);
            $table->longText('prompt_used');
            $table->string('tier', 10);
            $table->uuid('ai_job_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['asset_id', 'version_number']);
            $table->foreign('asset_id')->references('id')->on('project_assets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_asset_images');
    }
};

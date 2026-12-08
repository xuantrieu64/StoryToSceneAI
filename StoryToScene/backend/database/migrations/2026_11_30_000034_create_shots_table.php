<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('storyboard_id');
            $table->unsignedBigInteger('scene_id');
            $table->integer('shot_number');
            $table->float('order_index');
            $table->longText('description');
            $table->longText('visual_prompt')->nullable();
            $table->string('shot_size', 30)->nullable();
            $table->string('camera_movement', 100)->nullable();
            $table->string('dialogue_kind', 20)->nullable();
            $table->unsignedBigInteger('speaker_asset_id')->nullable();
            $table->string('speaker_name', 100)->nullable();
            $table->longText('dialogue_text')->nullable();
            $table->string('delivery', 100)->nullable();
            $table->string('sound_fx_description', 500)->nullable();
            $table->decimal('duration_seconds', 5, 2)->default(4);
            $table->unsignedBigInteger('active_image_variant_id')->nullable();
            $table->unsignedBigInteger('active_video_variant_id')->nullable();
            $table->unsignedBigInteger('active_audio_id')->nullable();
            $table->timestamps();

            $table->foreign('storyboard_id')->references('id')->on('storyboards');
            $table->foreign('scene_id')->references('id')->on('scenes');
            $table->index(['storyboard_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shots');
    }
};

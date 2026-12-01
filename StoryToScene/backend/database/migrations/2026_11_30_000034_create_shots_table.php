<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shots', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('storyboard_id');
            $table->bigInteger('scene_id')->nullable();
            $table->integer('shot_number');
            $table->float('order_index');
            $table->longText('action_description');
            $table->longText('visual_prompt')->nullable();
            $table->string('shot_size', 50)->nullable();
            $table->string('camera_movement', 100)->nullable();
            $table->longText('dialogue')->nullable();
            $table->string('speaker_name', 100)->nullable();
            $table->string('sound_fx_description', 500)->nullable();
            $table->decimal('duration_seconds', 10, 2)->default(3);
            $table->bigInteger('active_image_variant_id')->nullable();
            $table->bigInteger('active_video_variant_id')->nullable();
            $table->bigInteger('active_audio_line_id')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('storyboard_id')->references('id')->on('storyboards');
            $table->foreign('scene_id')->references('id')->on('scenes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shots');
    }
};

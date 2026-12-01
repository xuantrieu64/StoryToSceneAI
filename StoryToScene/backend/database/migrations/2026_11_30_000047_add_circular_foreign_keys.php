<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->foreign('current_active_version_id')->references('id')->on('script_versions');
        });

        Schema::table('shots', function (Blueprint $table) {
            $table->foreign('active_image_variant_id')->references('id')->on('shot_image_variants');
            $table->foreign('active_video_variant_id')->references('id')->on('shot_video_variants');
            $table->foreign('active_audio_line_id')->references('id')->on('shot_audio_lines');
        });
    }

    public function down(): void
    {
        Schema::table('shots', function (Blueprint $table) {
            $table->dropForeign(['active_image_variant_id']);
            $table->dropForeign(['active_video_variant_id']);
            $table->dropForeign(['active_audio_line_id']);
        });

        Schema::table('scripts', function (Blueprint $table) {
            $table->dropForeign(['current_active_version_id']);
        });
    }
};

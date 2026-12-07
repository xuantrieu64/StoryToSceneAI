<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->foreign('episode_id')->references('id')->on('episodes');
        });

        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->foreign('episode_id')->references('id')->on('episodes');
        });

        Schema::table('scenes', function (Blueprint $table) {
            $table->foreign('location_asset_id')->references('id')->on('project_assets');
        });

        Schema::table('shot_assets', function (Blueprint $table) {
            $table->foreign('shot_id')->references('id')->on('shots');
            $table->foreign('asset_id')->references('id')->on('project_assets');
        });

        Schema::table('shot_audios', function (Blueprint $table) {
            $table->foreign('shot_id')->references('id')->on('shots');
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->foreign('active_script_version_id')->references('id')->on('script_versions');
        });

        Schema::table('project_assets', function (Blueprint $table) {
            $table->foreign('approved_image_id')->references('id')->on('project_asset_images');
        });

        Schema::table('shots', function (Blueprint $table) {
            $table->foreign('active_image_variant_id')->references('id')->on('shot_image_variants');
            $table->foreign('active_video_variant_id')->references('id')->on('shot_video_variants');
            $table->foreign('active_audio_id')->references('id')->on('shot_audios');
            $table->foreign('speaker_asset_id')->references('id')->on('project_assets');
        });

        Schema::table('ai_messages', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('usage_logs', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('project_asset_images', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('shot_audios', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('shot_image_variants', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('shot_video_variants', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs');
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->foreign('reservation_id')->references('id')->on('credit_reservations');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreign('narrator_tts_voice_id')->references('id')->on('tts_voices');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign(['narrator_tts_voice_id']);
        });
        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->dropForeign(['reservation_id']);
        });
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('shot_video_variants', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('shot_image_variants', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('shot_audios', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('project_asset_images', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('usage_logs', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropForeign(['ai_job_id']);
        });
        Schema::table('shots', function (Blueprint $table) {
            $table->dropForeign(['speaker_asset_id']);
            $table->dropForeign(['active_audio_id']);
            $table->dropForeign(['active_video_variant_id']);
            $table->dropForeign(['active_image_variant_id']);
        });
        Schema::table('project_assets', function (Blueprint $table) {
            $table->dropForeign(['approved_image_id']);
        });
        Schema::table('episodes', function (Blueprint $table) {
            $table->dropForeign(['active_script_version_id']);
        });
        Schema::table('shot_assets', function (Blueprint $table) {
            $table->dropForeign(['asset_id']);
            $table->dropForeign(['shot_id']);
        });
        Schema::table('shot_audios', function (Blueprint $table) {
            $table->dropForeign(['shot_id']);
        });
        Schema::table('scenes', function (Blueprint $table) {
            $table->dropForeign(['location_asset_id']);
        });
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropForeign(['episode_id']);
        });
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropForeign(['episode_id']);
        });
    }
};

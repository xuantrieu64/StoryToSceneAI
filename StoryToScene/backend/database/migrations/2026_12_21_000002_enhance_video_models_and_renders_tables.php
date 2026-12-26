<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_models', 'pricing_unit')) {
                $table->string('pricing_unit', 20)->default('per_clip')->after('credits_per_unit');
            }
            if (! Schema::hasColumn('ai_models', 'config_json')) {
                $table->json('config_json')->nullable()->after('pricing_unit');
            }
            if (! Schema::hasColumn('ai_models', 'sort_order')) {
                $table->integer('sort_order')->default(0)->after('is_active');
            }
        });

        Schema::table('shot_video_variants', function (Blueprint $table) {
            if (! Schema::hasColumn('shot_video_variants', 'ai_model_id')) {
                $table->unsignedInteger('ai_model_id')->nullable()->after('source_image_variant_id');
                $table->foreign('ai_model_id')->references('id')->on('ai_models')->nullOnDelete();
            }
        });

        Schema::table('final_video_renders', function (Blueprint $table) {
            if (! Schema::hasColumn('final_video_renders', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->after('id');
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('final_video_renders', 'ai_model_id')) {
                $table->unsignedInteger('ai_model_id')->nullable()->after('storyboard_id');
                $table->foreign('ai_model_id')->references('id')->on('ai_models')->nullOnDelete();
            }
            if (! Schema::hasColumn('final_video_renders', 'external_job_id')) {
                $table->string('external_job_id', 200)->nullable()->after('progress_percent');
            }
            if (! Schema::hasColumn('final_video_renders', 'credits_consumed')) {
                $table->integer('credits_consumed')->default(0)->after('total_duration_seconds');
            }
        });
    }

    public function down(): void
    {
        Schema::table('final_video_renders', function (Blueprint $table) {
            if (Schema::hasColumn('final_video_renders', 'ai_model_id')) {
                $table->dropForeign(['ai_model_id']);
                $table->dropColumn('ai_model_id');
            }
            if (Schema::hasColumn('final_video_renders', 'user_id')) {
                $table->dropForeign(['user_id']);
                $table->dropColumn('user_id');
            }
            foreach (['external_job_id', 'credits_consumed'] as $column) {
                if (Schema::hasColumn('final_video_renders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('shot_video_variants', function (Blueprint $table) {
            if (Schema::hasColumn('shot_video_variants', 'ai_model_id')) {
                $table->dropForeign(['ai_model_id']);
                $table->dropColumn('ai_model_id');
            }
        });

        Schema::table('ai_models', function (Blueprint $table) {
            foreach (['pricing_unit', 'config_json', 'sort_order'] as $column) {
                if (Schema::hasColumn('ai_models', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

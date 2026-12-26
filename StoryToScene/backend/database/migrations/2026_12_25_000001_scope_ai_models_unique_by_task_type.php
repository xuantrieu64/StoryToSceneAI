<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            if (! Schema::hasIndex('ai_models', 'ai_models_provider_id_idx')) {
                $table->index('provider_id', 'ai_models_provider_id_idx');
            }
            if (Schema::hasIndex('ai_models', 'ai_models_provider_id_model_code_unique')) {
                $table->dropUnique('ai_models_provider_id_model_code_unique');
            }
            if (! Schema::hasIndex('ai_models', 'ai_models_provider_task_model_unique')) {
                $table->unique(['provider_id', 'task_type', 'model_code'], 'ai_models_provider_task_model_unique');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            if (! Schema::hasIndex('ai_models', 'ai_models_provider_id_model_code_unique')) {
                $table->unique(['provider_id', 'model_code'], 'ai_models_provider_id_model_code_unique');
            }
            if (Schema::hasIndex('ai_models', 'ai_models_provider_task_model_unique')) {
                $table->dropUnique('ai_models_provider_task_model_unique');
            }
            if (Schema::hasIndex('ai_models', 'ai_models_provider_id_idx')) {
                $table->dropIndex('ai_models_provider_id_idx');
            }
        });
    }
};

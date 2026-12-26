<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedInteger('provider_id')->nullable();
            $table->unsignedInteger('model_id')->nullable();
            $table->uuid('ai_job_id')->nullable();
            $table->string('task_type', 30);
            $table->integer('credits_charged')->default(0);
            $table->decimal('provider_cost_vnd', 12, 2)->default(0);
            $table->string('status', 20)->default('success');
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->nullOnDelete();
            $table->foreign('provider_id')->references('id')->on('ai_providers')->nullOnDelete();
            $table->foreign('model_id')->references('id')->on('ai_models')->nullOnDelete();
            $table->foreign('ai_job_id')->references('id')->on('ai_jobs')->nullOnDelete();

            $table->index(['task_type', 'created_at']);
            $table->index(['provider_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};

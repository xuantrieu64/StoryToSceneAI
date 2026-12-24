<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_providers', 'monthly_budget_vnd')) {
                $table->decimal('monthly_budget_vnd', 16, 2)->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('ai_providers', 'used_budget_vnd')) {
                $table->decimal('used_budget_vnd', 16, 2)->default(0)->after('monthly_budget_vnd');
            }
            if (! Schema::hasColumn('ai_providers', 'alert_threshold_pct')) {
                $table->decimal('alert_threshold_pct', 5, 4)->default(0.8000)->after('used_budget_vnd');
            }
            if (! Schema::hasColumn('ai_providers', 'health_status')) {
                $table->string('health_status', 20)->default('ok')->after('alert_threshold_pct');
            }
            if (! Schema::hasColumn('ai_providers', 'last_error_message')) {
                $table->string('last_error_message', 500)->nullable()->after('health_status');
            }
            if (! Schema::hasColumn('ai_providers', 'budget_reset_at')) {
                $table->dateTime('budget_reset_at')->nullable()->after('last_error_message');
            }
        });

        Schema::table('ai_models', function (Blueprint $table) {
            $addedTaskType = false;
            if (! Schema::hasColumn('ai_models', 'task_type')) {
                $table->string('task_type', 30)->nullable()->after('model_type');
                $addedTaskType = true;
            }
            if (! Schema::hasColumn('ai_models', 'driver_key')) {
                $table->string('driver_key', 50)->nullable()->after('task_type');
            }
            if (! Schema::hasColumn('ai_models', 'is_default_for_task')) {
                $table->boolean('is_default_for_task')->default(false)->after('driver_key');
            }
            if (! Schema::hasColumn('ai_models', 'provider_cost_vnd')) {
                $table->decimal('provider_cost_vnd', 12, 2)->default(0)->after('credits_per_unit');
            }
            if (! Schema::hasColumn('ai_models', 'margin_pct')) {
                $table->decimal('margin_pct', 5, 4)->nullable()->after('provider_cost_vnd');
            }
            if ($addedTaskType && ! Schema::hasIndex('ai_models', 'ai_models_task_lookup_idx')) {
                $table->index(['task_type', 'is_active', 'is_default_for_task'], 'ai_models_task_lookup_idx');
            }
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('credit_transactions', 'task_type')) {
                $table->string('task_type', 30)->nullable()->after('type');
            }
            if (! Schema::hasColumn('credit_transactions', 'provider_cost_vnd')) {
                $table->decimal('provider_cost_vnd', 12, 2)->default(0)->after('task_type');
            }
        });

        Schema::table('credit_purchases', function (Blueprint $table) {
            if (! Schema::hasColumn('credit_purchases', 'order_code')) {
                $table->string('order_code', 50)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('credit_purchases', 'received_amount')) {
                $table->decimal('received_amount', 12, 2)->default(0)->after('amount_paid');
            }
            if (! Schema::hasColumn('credit_purchases', 'expires_at')) {
                $table->dateTime('expires_at')->nullable()->after('gateway_payload_json');
            }
        });
    }

    public function down(): void
    {
        Schema::table('credit_purchases', function (Blueprint $table) {
            foreach (['expires_at', 'received_amount'] as $col) {
                if (Schema::hasColumn('credit_purchases', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('credit_purchases', 'order_code')) {
                $table->dropUnique(['order_code']);
                $table->dropColumn('order_code');
            }
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            foreach (['provider_cost_vnd', 'task_type'] as $col) {
                if (Schema::hasColumn('credit_transactions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('ai_models', function (Blueprint $table) {
            if (Schema::hasColumn('ai_models', 'task_type')) {
                $table->dropIndex('ai_models_task_lookup_idx');
            }
            foreach (['margin_pct', 'provider_cost_vnd', 'is_default_for_task', 'driver_key', 'task_type'] as $col) {
                if (Schema::hasColumn('ai_models', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('ai_providers', function (Blueprint $table) {
            foreach (['budget_reset_at', 'last_error_message', 'health_status', 'alert_threshold_pct', 'used_budget_vnd', 'monthly_budget_vnd'] as $col) {
                if (Schema::hasColumn('ai_providers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

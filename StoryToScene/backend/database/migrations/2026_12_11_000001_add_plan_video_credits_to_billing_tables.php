<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('included_video_credits')->default(0)->after('voice_chars_per_cycle');
        });

        Schema::table('credit_wallets', function (Blueprint $table) {
            $table->bigInteger('plan_credits')->default(0)->after('user_id');
            $table->bigInteger('held_plan_credits')->default(0)->after('plan_credits');
        });

        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->integer('held_plan_amount')->default(0)->after('held_amount');
            $table->integer('held_purchased_amount')->default(0)->after('held_plan_amount');
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->bigInteger('plan_credits_change')->default(0)->after('type');
            $table->bigInteger('held_plan_credits_change')->default(0)->after('plan_credits_change');
            $table->bigInteger('plan_credits_after')->default(0)->after('held_plan_credits_change');
            $table->bigInteger('held_plan_credits_after')->default(0)->after('plan_credits_after');
        });
    }

    public function down(): void
    {
        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'plan_credits_change',
                'held_plan_credits_change',
                'plan_credits_after',
                'held_plan_credits_after',
            ]);
        });

        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->dropColumn(['held_plan_amount', 'held_purchased_amount']);
        });

        Schema::table('credit_wallets', function (Blueprint $table) {
            $table->dropColumn(['plan_credits', 'held_plan_credits']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('included_video_credits');
        });
    }
};

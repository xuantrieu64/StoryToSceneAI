<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_webhook_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32)->default('vietqr');
            $table->string('transaction_code', 100)->nullable()->index();
            $table->string('order_code', 32)->nullable()->index();
            $table->unsignedBigInteger('user_subscription_id')->nullable()->index();
            $table->string('transfer_type', 16)->nullable();
            $table->string('receiving_account', 64)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status', 48)->index();
            $table->string('ip_address', 45)->nullable();
            $table->json('payload_json')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();

            $table->foreign('user_subscription_id')
                ->references('id')
                ->on('user_subscriptions')
                ->nullOnDelete();
        });

        Schema::create('subscription_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_subscription_id');
            $table->string('transaction_code', 100)->unique('subscription_transactions_tx_code_unique');
            $table->decimal('amount', 12, 2);
            $table->json('gateway_payload_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('received_at')->nullable();
            $table->timestamps();

            $table->foreign('user_subscription_id')
                ->references('id')
                ->on('user_subscriptions')
                ->cascadeOnDelete();
            $table->index(['user_subscription_id', 'created_at'], 'subscription_transactions_sub_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_transactions');
        Schema::dropIfExists('payment_webhook_logs');
    }
};

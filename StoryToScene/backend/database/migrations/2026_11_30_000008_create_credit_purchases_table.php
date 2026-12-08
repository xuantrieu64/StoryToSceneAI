<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('credit_package_id');
            $table->decimal('amount_paid', 12, 2);
            $table->string('payment_status', 20)->default('pending');
            $table->string('payment_method', 50);
            $table->string('transaction_code', 100)->nullable();
            $table->json('gateway_payload_json')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('credit_package_id')->references('id')->on('credit_packages');
            $table->unique('transaction_code', 'credit_purchases_transaction_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_purchases');
    }
};

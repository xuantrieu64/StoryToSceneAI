<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('plan_id');
            $table->decimal('amount_paid', 12, 2);
            $table->string('payment_method', 50)->default('qr_bank');
            $table->string('payment_status', 20)->default('pending');
            $table->string('transaction_code', 100)->nullable();
            $table->dateTime('start_date', 6);
            $table->dateTime('end_date', 6);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('plan_id')->references('id')->on('plans');
        });
        // Cho phép nhiều NULL: SQL Server cần unique có lọc; MySQL/SQLite/PostgreSQL thì unique thường đã cho phép.
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX user_subscriptions_transaction_code_unique ON user_subscriptions (transaction_code) WHERE transaction_code IS NOT NULL');
        } else {
            Schema::table('user_subscriptions', fn (Blueprint $table) => $table->unique('transaction_code', 'user_subscriptions_transaction_code_unique'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_subscriptions');
    }
};

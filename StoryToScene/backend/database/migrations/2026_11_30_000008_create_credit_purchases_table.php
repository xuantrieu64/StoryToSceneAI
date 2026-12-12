<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('credit_package_id')->references('id')->on('credit_packages');
        });
        // Cho phép nhiều NULL: SQL Server cần unique có lọc; MySQL/SQLite/PostgreSQL thì unique thường đã cho phép.
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX credit_purchases_transaction_code_unique ON credit_purchases (transaction_code) WHERE transaction_code IS NOT NULL');
        } else {
            Schema::table('credit_purchases', fn (Blueprint $table) => $table->unique('transaction_code', 'credit_purchases_transaction_code_unique'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_purchases');
    }
};

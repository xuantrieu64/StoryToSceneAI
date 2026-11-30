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
            $table->bigInteger('user_id');
            $table->integer('credit_package_id');
            $table->decimal('amount_paid', 12, 2);
            $table->string('payment_status', 20)->default('pending');
            $table->string('payment_method', 50);
            $table->string('transaction_code', 100)->nullable();
            $table->dateTime('paid_at', 7)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('credit_package_id')->references('id')->on('credit_packages');
        });
            DB::statement("CREATE UNIQUE INDEX credit_purchases_transaction_code_unique ON credit_purchases (transaction_code) WHERE transaction_code IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_purchases');
    }
};

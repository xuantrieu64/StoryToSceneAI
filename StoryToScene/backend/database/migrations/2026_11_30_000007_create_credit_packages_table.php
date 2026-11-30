<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_packages', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->decimal('price_vnd', 12, 2);
            $table->bigInteger('credit_amount');
            $table->integer('validity_days')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_packages');
    }
};

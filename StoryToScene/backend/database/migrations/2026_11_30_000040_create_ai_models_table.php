<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('provider_id');
            $table->string('model_code', 100);
            $table->string('display_name', 100)->nullable();
            $table->string('model_type', 10);
            $table->string('tier', 10)->nullable();
            $table->integer('credits_per_unit')->default(0);
            $table->boolean('is_active')->default(true);

            $table->foreign('provider_id')->references('id')->on('ai_providers');
            $table->unique(['provider_id', 'model_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('provider_id');
            $table->string('model_code', 100);
            $table->string('model_type', 30);

            $table->foreign('provider_id')->references('id')->on('ai_providers');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};

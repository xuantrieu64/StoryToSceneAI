<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider_name', 50)->unique();
            $table->boolean('is_active')->default(true);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};

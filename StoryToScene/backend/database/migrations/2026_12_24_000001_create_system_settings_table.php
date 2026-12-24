<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->increments('id');
            $table->boolean('app_ai_enabled')->default(true);
            $table->string('maintenance_message', 255)->nullable();
            $table->decimal('credit_face_value_vnd', 10, 2)->default(10.00);
            $table->decimal('default_margin_pct', 5, 4)->default(0.1000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};

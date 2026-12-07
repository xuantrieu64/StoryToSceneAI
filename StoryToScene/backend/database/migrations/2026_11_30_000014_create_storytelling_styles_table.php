<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('storytelling_styles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->string('sample_image_url', 500)->nullable();
            $table->longText('description')->nullable();
            $table->longText('narration_prompt');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storytelling_styles');
    }
};

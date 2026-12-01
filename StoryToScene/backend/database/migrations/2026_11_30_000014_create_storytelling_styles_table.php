<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storytelling_styles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->string('sample_image_url', 500)->nullable();
            $table->longText('description')->nullable();

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storytelling_styles');
    }
};

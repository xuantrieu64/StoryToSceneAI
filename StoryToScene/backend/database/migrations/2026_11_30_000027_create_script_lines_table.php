<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('script_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('scene_id');
            $table->integer('line_order');
            $table->string('line_type', 20);
            $table->string('speaker_name', 100)->nullable();
            $table->string('delivery', 100)->nullable();
            $table->longText('content');

            $table->unique(['scene_id', 'line_order']);
            $table->foreign('scene_id')->references('id')->on('scenes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_lines');
    }
};

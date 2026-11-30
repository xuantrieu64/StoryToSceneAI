<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('script_dialogues', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('scene_id');
            $table->integer('dialogue_order');
            $table->string('character_name', 100);
            $table->longText('dialogue_text');

            $table->foreign('scene_id')->references('id')->on('scenes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_dialogues');
    }
};

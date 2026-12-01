<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('script_actions', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('scene_id');
            $table->integer('action_order');
            $table->longText('action_text');

            $table->foreign('scene_id')->references('id')->on('scenes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_actions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenes', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('version_id');
            $table->integer('scene_order');
            $table->string('scene_title', 255);
            $table->longText('description')->nullable();

            $table->foreign('version_id')->references('id')->on('script_versions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scenes');
    }
};

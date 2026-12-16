<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('script_version_id');
            $table->integer('scene_order');
            $table->string('title', 255);
            $table->longText('description')->nullable();
            $table->unsignedBigInteger('location_asset_id')->nullable();

            $table->unique(['script_version_id', 'scene_order']);
            $table->foreign('script_version_id')->references('id')->on('script_versions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scenes');
    }
};

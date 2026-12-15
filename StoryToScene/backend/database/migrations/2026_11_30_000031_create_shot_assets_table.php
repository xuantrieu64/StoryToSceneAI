<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_assets', function (Blueprint $table) {
            $table->unsignedBigInteger('shot_id');
            $table->unsignedBigInteger('asset_id');
            $table->primary(['shot_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_assets');
    }
};

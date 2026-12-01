<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('props', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id');
            $table->string('prop_name', 100);
            $table->longText('description')->nullable();
            $table->string('approved_image_url', 500)->nullable();

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('props');
    }
};

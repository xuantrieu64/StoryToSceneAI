<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('project_id');
            $table->string('name', 100);
            $table->string('role_type', 50)->nullable();
            $table->longText('description')->nullable();
            $table->bigInteger('approved_image_id')->nullable();
            $table->boolean('is_appearance_locked')->default(false);
            $table->longText('visual_prompt')->nullable();
            $table->longText('lock_metadata_json')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('characters');
    }
};

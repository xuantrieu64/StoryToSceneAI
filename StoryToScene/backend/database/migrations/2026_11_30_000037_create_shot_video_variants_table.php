<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_video_variants', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('shot_id');
            $table->string('video_url', 500);
            $table->longText('motion_prompt_used')->nullable();
            $table->integer('credits_consumed')->default(1);
            $table->boolean('is_active')->default(false);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('shot_id')->references('id')->on('shots');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_video_variants');
    }
};

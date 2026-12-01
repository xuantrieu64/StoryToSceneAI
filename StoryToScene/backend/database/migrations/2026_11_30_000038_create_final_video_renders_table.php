<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('final_video_renders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('storyboard_id');
            $table->string('final_video_url', 500)->nullable();
            $table->string('srt_subtitle_url', 500)->nullable();
            $table->string('render_status', 30)->default('PENDING');
            $table->longText('error_message')->nullable();
            $table->dateTime('rendered_at', 7)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('storyboard_id')->references('id')->on('storyboards');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('final_video_renders');
    }
};

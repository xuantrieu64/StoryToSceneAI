<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shot_audio_lines', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('shot_id');
            $table->string('audio_url', 500);
            $table->string('voice_code', 50);
            $table->string('speed_rate', 20)->default('Normal');
            $table->integer('char_count');
            $table->decimal('audio_duration_seconds', 10, 2);
            $table->boolean('is_active')->default(false);
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('shot_id')->references('id')->on('shots');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shot_audio_lines');
    }
};

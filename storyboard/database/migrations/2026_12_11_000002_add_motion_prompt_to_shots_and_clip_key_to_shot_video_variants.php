<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shots', function (Blueprint $table) {
            $table->longText('motion_prompt')->nullable()->after('visual_prompt');
        });

        Schema::table('shot_video_variants', function (Blueprint $table) {
            $table->string('clip_key', 64)->nullable()->after('credits_consumed');
        });
    }

    public function down(): void
    {
        Schema::table('shot_video_variants', function (Blueprint $table) {
            $table->dropColumn('clip_key');
        });

        Schema::table('shots', function (Blueprint $table) {
            $table->dropColumn('motion_prompt');
        });
    }
};

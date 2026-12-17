<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tts_voices', function (Blueprint $table) {
            if (! Schema::hasColumn('tts_voices', 'provider')) {
                $table->string('provider', 50)->default('resona')->after('provider_voice_id');
            }
            if (! Schema::hasColumn('tts_voices', 'description')) {
                $table->string('description', 255)->nullable()->after('label');
            }
            if (! Schema::hasColumn('tts_voices', 'created_at')) {
                $table->timestamps();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tts_voices', function (Blueprint $table) {
            foreach (['created_at', 'updated_at', 'description', 'provider'] as $column) {
                if (Schema::hasColumn('tts_voices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

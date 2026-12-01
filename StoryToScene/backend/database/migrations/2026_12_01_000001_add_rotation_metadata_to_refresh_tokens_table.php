<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table): void {
            $table->dateTime('family_expires_at', 7)->nullable();
            $table->bigInteger('replaced_by')->nullable();
            $table->foreign('replaced_by')->references('id')->on('refresh_tokens');
        });
    }

    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table): void {
            $table->dropForeign(['replaced_by']);
            $table->dropColumn(['family_expires_at', 'replaced_by']);
        });
    }
};

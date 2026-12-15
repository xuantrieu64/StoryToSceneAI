<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('script_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('episode_id');
            $table->integer('version_number');
            $table->string('source', 20);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('restored_from_version_id')->nullable();
            $table->integer('total_char_count')->default(0);
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['episode_id', 'version_number']);
            $table->foreign('episode_id')->references('id')->on('episodes');
            $table->foreign('created_by')->references('id')->on('users');
            $table->foreign('restored_from_version_id')->references('id')->on('script_versions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_versions');
    }
};

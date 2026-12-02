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
            $table->unsignedBigInteger('script_id');
            $table->integer('version_number');
            $table->integer('total_char_count')->default(0);
            $table->longText('snapshot_json');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('script_id')->references('id')->on('scripts');
            $table->foreign('created_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_versions');
    }
};

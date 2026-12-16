<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_error_logs', function (Blueprint $table) {
            $table->id();
            $table->string('error_source', 255);
            $table->string('message', 1000);
            $table->longText('stack_trace');
            $table->json('context_json')->nullable();
            $table->dateTime('logged_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_error_logs');
    }
};

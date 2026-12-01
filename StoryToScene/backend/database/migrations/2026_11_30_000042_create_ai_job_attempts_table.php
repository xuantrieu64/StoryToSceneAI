<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_job_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('job_id');
            $table->integer('attempt_number');
            $table->integer('provider_id');
            $table->string('response_code', 50)->nullable();
            $table->longText('error_message')->nullable();
            $table->integer('execution_time_ms')->nullable();
            $table->dateTime('attempted_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('job_id')->references('id')->on('ai_jobs');
            $table->foreign('provider_id')->references('id')->on('ai_providers');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_job_attempts');
    }
};

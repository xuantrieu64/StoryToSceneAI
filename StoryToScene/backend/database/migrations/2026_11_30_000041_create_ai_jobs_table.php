<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_jobs', function (Blueprint $table) {
            $table->uuid('id')->default(DB::raw('NEWSEQUENTIALID()'))->primary();
            $table->bigInteger('user_id');
            $table->bigInteger('project_id');
            $table->string('job_type', 50);
            $table->string('status', 30)->default('QUEUED');
            $table->longText('payload_json');
            $table->longText('result_json')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));
            $table->dateTime('updated_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('project_id')->references('id')->on('projects');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_jobs');
    }
};

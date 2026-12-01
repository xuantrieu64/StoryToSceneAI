<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_error_logs', function (Blueprint $table) {
            $table->id();
            $table->string('error_source', 255);
            $table->longText('stack_trace');
            $table->dateTime('logged_at', 7)->default(DB::raw('SYSDATETIME()'));

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_error_logs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('action', 100);
            $table->string('entity_name', 100);
            $table->string('entity_id', 100);
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};

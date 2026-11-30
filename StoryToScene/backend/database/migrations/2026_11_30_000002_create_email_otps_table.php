<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_otps', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id')->nullable();
            $table->uuid('challenge_id')->unique();
            $table->string('email', 255);
            $table->string('purpose', 30);
            $table->string('otp_hash', 64);
            $table->tinyInteger('attempts')->default(0);
            $table->tinyInteger('send_count')->default(1);
            $table->dateTime('expires_at', 7);
            $table->dateTime('last_sent_at', 7);
            $table->dateTime('consumed_at', 7)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_otps');
    }
};

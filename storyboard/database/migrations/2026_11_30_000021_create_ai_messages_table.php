<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('sender', 20);
            $table->longText('message_text');
            $table->json('structured_data_json')->nullable();
            $table->string('status', 20)->default('completed');
            $table->uuid('ai_job_id')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('conversation_id')->references('id')->on('ai_conversations');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};

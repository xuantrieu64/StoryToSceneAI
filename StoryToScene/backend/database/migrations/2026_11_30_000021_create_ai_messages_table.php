<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('conversation_id');
            $table->string('sender', 20);
            $table->longText('message_text');
            $table->longText('structured_data_json')->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('conversation_id')->references('id')->on('ai_conversations');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};

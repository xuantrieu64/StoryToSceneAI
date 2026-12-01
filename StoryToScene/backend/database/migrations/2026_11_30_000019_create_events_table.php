<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('chapter_id');
            $table->integer('event_order');
            $table->longText('description');
            $table->string('location_setting', 255)->nullable();
            $table->dateTime('created_at', 7)->default(DB::raw('SYSDATETIME()'));

            $table->foreign('chapter_id')->references('id')->on('chapters');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

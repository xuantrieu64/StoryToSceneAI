<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->string('template_code', 100)->unique();
            $table->longText('system_prompt');
            $table->longText('user_prompt_template');
            $table->integer('version')->default(1);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prompt_templates');
    }
};

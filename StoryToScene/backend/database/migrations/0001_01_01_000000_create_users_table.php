<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 255)->nullable();
            $table->string('email', 255)->unique();
            $table->string('password', 255)->nullable();
            $table->string('google_id', 255)->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->string('role', 20)->default('user');
            $table->string('status', 20)->default('Active');
            $table->dateTime('two_factor_enabled_at', 6)->nullable();
            $table->longText('two_factor_recovery_codes')->nullable();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->dateTime('last_login_at', 6)->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->dateTime('password_changed_at', 6)->nullable();
            $table->softDeletes('deleted_at', 6);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->useCurrent();
        });
        // Cho phép nhiều NULL: SQL Server cần unique có lọc; MySQL/SQLite/PostgreSQL thì unique thường đã cho phép.
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('CREATE UNIQUE INDEX users_google_id_unique ON users (google_id) WHERE google_id IS NOT NULL');
        } else {
            Schema::table('users', fn (Blueprint $table) => $table->unique('google_id', 'users_google_id_unique'));
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};

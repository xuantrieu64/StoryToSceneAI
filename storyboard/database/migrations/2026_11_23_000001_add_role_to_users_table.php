<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vai trò người dùng: 'user' (mặc định) hoặc 'admin' (quản trị nội dung, vd. Blog).
     */
    public function up(): void
    {
        // Bảng users mới (create_users_table) đã có sẵn cột role → bỏ qua.
        if (Schema::hasColumn('users', 'role')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('password')->index();
        });
    }

    public function down(): void
    {
        // Không xoá cột role: nó thuộc về create_users_table.
    }
};

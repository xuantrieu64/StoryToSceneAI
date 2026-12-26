<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Tạo tài khoản quản trị (hoặc nâng quyền tài khoản có sẵn).
 *
 *   php artisan blog:create-admin admin@example.com --name="Ban biên tập"
 *
 * Không truyền --password: lệnh hỏi mật khẩu (ẩn ký tự); khi chạy không tương tác
 * sẽ tự sinh mật khẩu ngẫu nhiên và in ra một lần.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'blog:create-admin
        {email : Email đăng nhập}
        {--name= : Tên hiển thị (mặc định: phần trước @ của email)}
        {--password= : Mật khẩu (tối thiểu 10 ký tự)}';

    protected $description = 'Tạo hoặc nâng quyền tài khoản quản trị Blog';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->fails()) {
            $this->error('Email không hợp lệ.');

            return self::FAILURE;
        }

        $user = User::withTrashed()->where('email', $email)->first();
        $password = $this->option('password');
        $generated = false;

        if ($user && $user->trashed()) {
            $user->restore();
        }

        if (! $user || $password) {
            if (! $password && $this->input->isInteractive()) {
                $password = $this->secret('Mật khẩu (tối thiểu 10 ký tự)');
            }
            if (! $password) {
                $password = Str::password(16);
                $generated = true;
            }
            if (mb_strlen((string) $password) < 10) {
                $this->error('Mật khẩu cần tối thiểu 10 ký tự.');

                return self::FAILURE;
            }
        }

        $user ??= new User(['email' => $email]);
        $user->name = $this->option('name') ?: ($user->name ?: Str::before($email, '@'));
        if ($password) {
            $user->password = $password;
        }
        $user->role = User::ROLE_ADMIN;
        $user->email_verified_at ??= now();
        $user->save();

        $this->info("Tài khoản quản trị: {$user->email} (id {$user->id}).");
        if ($generated) {
            $this->warn("Mật khẩu được tạo tự động (chỉ hiển thị một lần): {$password}");
        }

        return self::SUCCESS;
    }
}

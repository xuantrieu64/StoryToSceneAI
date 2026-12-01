<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    protected $table = 'users';

    /**
     * `role` KHÔNG nằm trong Fillable: chỉ đổi qua lệnh quản trị (`blog:create-admin`)
     * hoặc gán trực tiếp trong code, không bao giờ từ dữ liệu người dùng gửi lên.
     * `name` là bí danh của `full_name` (xem accessor `name()` bên dưới) cho phần Blog.
     */
    protected $fillable = [
        'full_name',
        'name',
        'email',
        'password',
        'google_id',
        'avatar_url',
        'two_factor_enabled_at',
        'two_factor_recovery_codes',
        'email_verified_at',
        'remember_token',
        'last_login_at',
        'last_login_ip',
        'password_changed_at',
    ];

    protected $attributes = [
        'role' => self::ROLE_USER,
    ];

    protected $hidden = [
        'password',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_recovery_codes' => 'array',
            'two_factor_enabled_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'deleted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function emailOtps(): HasMany
    {
        return $this->hasMany(EmailOtp::class, 'user_id');
    }

    public function refreshTokens(): HasMany
    {
        return $this->hasMany(RefreshToken::class, 'user_id');
    }

    public function userSubscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class, 'user_id');
    }

    public function quota(): HasOne
    {
        return $this->hasOne(UserQuota::class, 'user_id');
    }

    public function creditPurchases(): HasMany
    {
        return $this->hasMany(CreditPurchase::class, 'user_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(CreditWallet::class, 'user_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'user_id');
    }

    public function createdScriptVersions(): HasMany
    {
        return $this->hasMany(ScriptVersion::class, 'created_by');
    }

    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class, 'user_id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'user_id');
    }

    public function creditWallet(): HasOne
    {
        return $this->hasOne(CreditWallet::class, 'user_id');
    }

    public function hasTwoFactorEnabled(): bool
    {
        return ! is_null($this->two_factor_enabled_at);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Bí danh `name` ↔ cột `full_name` (code Blog/Admin dùng `name`). */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->full_name,
            set: fn (?string $value) => ['full_name' => $value],
        );
    }
}

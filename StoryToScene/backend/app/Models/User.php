<?php

namespace App\Models;

use App\Services\Ai\AiQuotaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    public const ROLES = [self::ROLE_USER, self::ROLE_ADMIN];

    public const STATUS_ACTIVE = 'Active';

    public const STATUS_SUSPENDED = 'Suspended';

    public const STATUS_BANNED = 'Banned';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_BANNED];

    public const ONLINE_WINDOW_MINUTES = 5;

    protected $table = 'users';

    /**
     * `role` và `status` KHÔNG nằm trong Fillable: chỉ đổi qua thao tác quản trị hoặc lệnh CLI,
     * không bao giờ từ dữ liệu người dùng gửi lên.
     * `name` là bí danh của `full_name` (xem accessor `name()` bên dưới).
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
        'last_seen_at',
        'password_changed_at',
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
            'last_seen_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'deleted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** Bí danh `name` trỏ tới `full_name` để tương thích với Auth/Blog Resource. */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->full_name,
            set: fn (?string $value): array => ['full_name' => $value],
        );
    }

    public function emailOtps(): HasMany
    {
        return $this->hasMany(EmailOtp::class, 'user_id');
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
        return $this->hasMany(UserNotification::class, 'user_id');
    }

    public function usageLogs(): HasMany
    {
        return $this->hasMany(UsageLog::class, 'user_id');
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

    public function currentPlan(): ?Plan
    {
        // Ưu tiên lấy từ quota (nguồn chính thức theo thiết kế CSDL)
        $quota = $this->relationLoaded('quota')
            ? $this->quota
            : $this->quota()->with('currentPlan')->first();

        $plan = $quota?->currentPlan;

        if ($quota !== null && $plan !== null) {
            $today = now()->toDateString();
            $cycleEnd = $quota->cycle_end_date?->toDateString();
            $isPaidPlan = (float) $plan->price_vnd > 0;
            $needsExpiryCheck = $cycleEnd === null || $cycleEnd < $today;

            if (! $needsExpiryCheck && $isPaidPlan) {
                $hasPaidSub = $this->userSubscriptions()
                    ->where('payment_status', UserSubscription::STATUS_PAID)
                    ->exists();
                if ($hasPaidSub) {
                    $hasActiveSub = $this->userSubscriptions()
                        ->where('payment_status', UserSubscription::STATUS_PAID)
                        ->whereNotNull('end_date')
                        ->where('end_date', '>', now())
                        ->exists();
                    $needsExpiryCheck = ! $hasActiveSub;
                }
            }

            if ($needsExpiryCheck) {
                return app(AiQuotaService::class)->resolveQuota($this)['plan'];
            }

            return $plan;
        }

        // Fallback: user chưa có quota → trả về gói FREE mặc định
        return Plan::whereRaw('LOWER(code) = ?', ['free'])->first()
            ?? Plan::orderBy('price_vnd')->first();
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isActive(): bool
    {
        return ($this->status ?? self::STATUS_ACTIVE) === self::STATUS_ACTIVE;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isBanned(): bool
    {
        return $this->status === self::STATUS_BANNED;
    }

    public function activeAccessTokens(): MorphMany
    {
        return $this->tokens()
            ->where('name', '!=', '2fa-challenge')
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public static function hasLastSeenColumn(): bool
    {
        $cacheKey = 'schema:users:has_last_seen_at';
        $cached = Cache::get($cacheKey);
        if (is_bool($cached)) {
            return $cached;
        }

        $exists = Schema::hasColumn('users', 'last_seen_at');
        Cache::put($cacheKey, $exists, $exists ? now()->addHours(6) : now()->addSeconds(5));

        return $exists;
    }

    public function scopeOnline(Builder $query): Builder
    {
        $cutoff = now()->subMinutes(self::ONLINE_WINDOW_MINUTES);
        $hasLastSeen = self::hasLastSeenColumn();

        return $query
            ->whereNull('deleted_at')
            ->where('status', self::STATUS_ACTIVE)
            ->when($hasLastSeen, fn (Builder $b) => $b->where('last_seen_at', '>=', $cutoff))
            ->whereHas('tokens', function (Builder $tokenQuery) use ($hasLastSeen, $cutoff): void {
                $tokenQuery
                    ->where('name', '!=', '2fa-challenge')
                    ->where(function (Builder $expiryQuery): void {
                        $expiryQuery->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    });

                if (! $hasLastSeen) {
                    $tokenQuery->where(function (Builder $activityQuery) use ($cutoff): void {
                        $activityQuery->where('last_used_at', '>=', $cutoff)
                            ->orWhere('created_at', '>=', $cutoff);
                    });
                }
            });
    }

    public function isOnline(): bool
    {
        if ($this->trashed() || ! $this->isActive()) {
            return false;
        }

        $cutoff = now()->subMinutes(self::ONLINE_WINDOW_MINUTES);
        $recentlySeen = Cache::has("user:online:{$this->id}")
            || ($this->last_seen_at !== null && $this->last_seen_at->gte($cutoff))
            || (! self::hasLastSeenColumn() && $this->last_login_at !== null && $this->last_login_at->gte($cutoff));

        if (! $recentlySeen) {
            return false;
        }

        if (array_key_exists('active_tokens_count', $this->attributes)) {
            return (int) $this->attributes['active_tokens_count'] > 0;
        }

        return $this->activeAccessTokens()->exists();
    }

    /** Trả về phương thức xác thực hiện có: password | google | both | none. */
    public function authMethod(): string
    {
        $hasPassword = is_string($this->password) && $this->password !== '';
        $hasGoogle = is_string($this->google_id) && $this->google_id !== '';

        if ($hasPassword && $hasGoogle) {
            return 'both';
        }
        if ($hasGoogle) {
            return 'google';
        }
        if ($hasPassword) {
            return 'password';
        }

        return 'none';
    }
}

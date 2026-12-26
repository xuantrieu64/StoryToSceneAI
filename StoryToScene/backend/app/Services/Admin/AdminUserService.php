<?php

namespace App\Services\Admin;

use App\Http\Resources\Admin\AdminUserDetailResource;
use App\Models\ActivityLog;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Auth\TokenService;
use App\Services\Billing\CreditWalletService;
use App\Services\UserPresenceService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AdminUserService
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly UserPresenceService $presence,
        private readonly CreditWalletService $creditWalletService,
    ) {}

    /**
     * Thống kê tổng quan 4 thẻ KPI + danh sách gói cước + số người đang online.
     */
    public function getStats(): array
    {
        $total = User::query()->count();
        $active = User::query()->where('status', User::STATUS_ACTIVE)->count();
        $restricted = User::query()->whereIn('status', [User::STATUS_SUSPENDED, User::STATUS_BANNED])->count();
        $trashed = User::onlyTrashed()->count();
        $online = User::query()->online()->count();

        $days = 14;
        $startDate = now()->subDays($days - 1)->startOfDay();

        $createdByDay = DB::table('users')
            ->selectRaw('DATE(created_at) as day, COUNT(*) as cnt')
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $startDate)
            ->groupBy('day')
            ->pluck('cnt', 'day');

        $deletedByDay = DB::table('users')
            ->selectRaw('DATE(deleted_at) as day, COUNT(*) as cnt')
            ->whereNotNull('deleted_at')
            ->where('deleted_at', '>=', $startDate)
            ->groupBy('day')
            ->pluck('cnt', 'day');

        $restrictedUpdatedByDay = DB::table('users')
            ->selectRaw('DATE(updated_at) as day, COUNT(*) as cnt')
            ->whereNull('deleted_at')
            ->whereIn('status', [User::STATUS_SUSPENDED, User::STATUS_BANNED])
            ->where('updated_at', '>=', $startDate)
            ->groupBy('day')
            ->pluck('cnt', 'day');

        $totalSeries = $this->buildCumulativeSeries($total, $createdByDay, $days);
        $activeSeries = $this->buildCumulativeSeries($active, $createdByDay, $days);
        $restrictedSeries = $this->buildCumulativeSeries($restricted, $restrictedUpdatedByDay, $days);
        $trashedSeries = $this->buildCumulativeSeries($trashed, $deletedByDay, $days);

        $plans = Plan::query()
            ->orderBy('price_vnd')
            ->get(['id', 'code', 'name', 'price_vnd', 'is_active'])
            ->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'price_vnd' => (float) $plan->price_vnd,
                'is_active' => (bool) $plan->is_active,
            ])
            ->values();

        return [
            'total' => [
                'count' => $total,
                'change_pct' => $this->computeWeekOverWeekGrowth('created_at', fn ($q) => $q->whereNull('deleted_at')),
                'series' => $totalSeries,
            ],
            'active' => [
                'count' => $active,
                'change_pct' => $this->computeWeekOverWeekGrowth('created_at', fn ($q) => $q->whereNull('deleted_at')->where('status', User::STATUS_ACTIVE)),
                'series' => $activeSeries,
            ],
            'restricted' => [
                'count' => $restricted,
                'change_pct' => $this->computeWeekOverWeekGrowth('updated_at', fn ($q) => $q->whereNull('deleted_at')->whereIn('status', [User::STATUS_SUSPENDED, User::STATUS_BANNED])),
                'series' => $restrictedSeries,
            ],
            'trashed' => [
                'count' => $trashed,
                'change_pct' => $this->computeWeekOverWeekGrowth('deleted_at', fn ($q) => $q->whereNotNull('deleted_at')),
                'series' => $trashedSeries,
            ],
            'online_count' => $online,
            'plans' => $plans,
        ];
    }

    /**
     * Danh sách người dùng phân trang kèm tìm kiếm & lọc.
     *
     * @param  array{q?: string, status?: string, role?: string, plan_code?: string, online_only?: bool, per_page?: int}  $filters
     */
    public function listUsers(array $filters): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $role = (string) ($filters['role'] ?? '');
        $planCode = mb_strtolower(trim((string) ($filters['plan_code'] ?? '')));
        $onlineOnly = (bool) ($filters['online_only'] ?? false);
        $perPage = max(5, min(50, (int) ($filters['per_page'] ?? 15)));

        $query = User::query()
            ->with(['quota.currentPlan', 'creditWallet'])
            ->withCount([
                'projects',
                'activeAccessTokens as active_tokens_count',
            ]);

        if ($status === 'trashed') {
            $query->onlyTrashed();
        } elseif ($status === 'restricted') {
            $query->whereIn('status', [User::STATUS_SUSPENDED, User::STATUS_BANNED]);
        } elseif (in_array($status, User::STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $w) use ($like): void {
                $w->where('full_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('last_login_ip', 'like', $like);
            });
        }

        if (in_array($role, User::ROLES, true)) {
            $query->where('role', $role);
        }

        if ($planCode !== '') {
            $query->where(function (Builder $planFilter) use ($planCode): void {
                $planFilter->whereHas('quota.currentPlan', function (Builder $p) use ($planCode): void {
                    $p->whereRaw('LOWER(code) = ?', [$planCode]);
                });

                if ($planCode === 'free') {
                    $planFilter->orWhereDoesntHave('quota');
                }
            });
        }

        if ($onlineOnly) {
            $query->online();
        }

        return $query
            ->orderByDesc(User::hasLastSeenColumn() ? 'last_seen_at' : 'last_login_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Tải chi tiết hồ sơ người dùng (Bảo mật, Hạn mức & Ví, Dự án & Nhật ký).
     */
    public function getUserDetail(User $user): User
    {
        $user->load([
            'quota.currentPlan',
            'creditWallet',
            'userSubscriptions' => fn ($q) => $q->with('plan:id,code,name')->latest('created_at')->limit(10),
            'projects' => fn ($q) => $q->latest('updated_at')->limit(10),
        ])->loadCount([
            'projects',
            'activeAccessTokens as active_tokens_count',
        ]);

        $transactions = $user->creditWallet
            ? CreditTransaction::query()
                ->where('wallet_id', $user->creditWallet->id)
                ->latest('created_at')
                ->limit(15)
                ->get()
            : collect();

        $user->setAttribute('recent_credit_transactions', AdminUserDetailResource::formatTransactions($transactions));

        $activities = ActivityLog::query()
            ->where(function (Builder $q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere(function (Builder $adminTarget) use ($user): void {
                        $adminTarget->where('entity_name', 'users')
                            ->where('entity_id', (string) $user->id);
                    });
            })
            ->latest('created_at')
            ->limit(25)
            ->get();

        $user->setRelation('activityLogs', $activities);

        return $user;
    }

    public function createUser(array $data, User $actor, ?string $ip = null): User
    {
        return DB::transaction(function () use ($data, $actor, $ip): User {
            $user = new User;
            $user->forceFill([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'status' => $data['status'],
                'email_verified_at' => ($data['email_verified'] ?? true) ? now() : null,
                'password_changed_at' => now(),
            ])->save();

            $wallet = $this->creditWalletService->getOrCreateWallet($user);

            $plan = isset($data['plan_id'])
                ? Plan::query()->find($data['plan_id'])
                : (Plan::query()->whereRaw('LOWER(code) = ?', ['free'])->first() ?? Plan::query()->orderBy('price_vnd')->first());

            if ($plan !== null) {
                $this->assignPlanQuota($user, $plan);
                if ((int) ($plan->included_video_credits ?? 0) > 0) {
                    $wallet = $this->creditWalletService->grantPlanCredits(
                        $user,
                        $plan,
                        'ADMIN_GRANT',
                        "admin_create_user_{$user->id}_plan_{$plan->id}",
                        false
                    );
                }
            }

            $initialCredits = (int) ($data['initial_credits'] ?? 0);
            if ($initialCredits > 0) {
                $this->applyWalletCreditDelta($wallet, $initialCredits, 'ADMIN_GRANT');
            }

            $this->recordAudit($actor, $user, 'ADMIN_CREATE_USER', $ip, [
                'role' => $user->role,
                'status' => $user->status,
                'plan_id' => $plan?->id,
                'initial_credits' => $initialCredits,
            ]);

            return $user->fresh(['quota.currentPlan', 'creditWallet'])
                ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
        });
    }

    public function updateUser(User $user, array $data, User $actor, ?string $ip = null): User
    {
        if ($user->id === $actor->id) {
            if ($data['role'] !== User::ROLE_ADMIN) {
                throw ValidationException::withMessages([
                    'role' => __('Không thể tự hạ quyền quản trị của chính mình.'),
                ]);
            }
            if ($data['status'] !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'status' => __('Không thể tự khóa hoặc cấm tài khoản đang đăng nhập.'),
                ]);
            }
        }

        return DB::transaction(function () use ($user, $data, $actor, $ip): User {
            $oldStatus = $user->status;
            $oldRole = $user->role;

            $attributes = [
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'status' => $data['status'],
            ];

            if (array_key_exists('email_verified', $data)) {
                if ($data['email_verified'] && $user->email_verified_at === null) {
                    $attributes['email_verified_at'] = now();
                } elseif (! $data['email_verified']) {
                    $attributes['email_verified_at'] = null;
                }
            }

            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
                $attributes['password_changed_at'] = now();
            }

            $user->forceFill($attributes)->save();

            if ($user->status !== User::STATUS_ACTIVE) {
                $this->tokens->revokeAll($user);
                $this->presence->forceOffline($user);
            }

            if (array_key_exists('plan_id', $data) && $data['plan_id'] !== null) {
                $plan = Plan::query()->find($data['plan_id']);
                if ($plan !== null) {
                    $this->assignPlanQuota($user, $plan);
                }
            }

            $this->recordAudit($actor, $user, 'ADMIN_UPDATE_USER', $ip, [
                'old_role' => $oldRole,
                'new_role' => $user->role,
                'old_status' => $oldStatus,
                'new_status' => $user->status,
            ]);

            return $user->fresh(['quota.currentPlan', 'creditWallet'])
                ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
        });
    }

    public function updateStatus(User $user, string $status, User $actor, ?string $ip = null): User
    {
        if ($user->id === $actor->id && $status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => __('Không thể tự khóa hoặc cấm tài khoản đang đăng nhập.'),
            ]);
        }

        return DB::transaction(function () use ($user, $status, $actor, $ip): User {
            $previous = $user->status;
            $user->forceFill(['status' => $status])->save();

            if ($status !== User::STATUS_ACTIVE) {
                $this->tokens->revokeAll($user);
                $this->presence->forceOffline($user);
            }

            $this->recordAudit($actor, $user, 'ADMIN_STATUS_CHANGE', $ip, [
                'from' => $previous,
                'to' => $status,
            ]);

            return $user->fresh(['quota.currentPlan', 'creditWallet'])
                ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
        });
    }

    public function softDeleteUser(User $user, User $actor, ?string $ip = null): void
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages([
                'user' => __('Không thể tự xóa tài khoản quản trị đang đăng nhập.'),
            ]);
        }

        DB::transaction(function () use ($user, $actor, $ip): void {
            if (! $user->trashed()) {
                $user->delete();
            }
            $this->tokens->revokeAll($user);
            $this->presence->forceOffline($user);
            $this->recordAudit($actor, $user, 'ADMIN_SOFT_DELETE_USER', $ip);
        });
    }

    public function restoreUser(User $user, User $actor, ?string $ip = null): User
    {
        return DB::transaction(function () use ($user, $actor, $ip): User {
            if ($user->trashed()) {
                $user->restore();
            }
            $this->recordAudit($actor, $user, 'ADMIN_RESTORE_USER', $ip);

            return $user->fresh(['quota.currentPlan', 'creditWallet'])
                ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
        });
    }

    public function forceDeleteUser(User $user, User $actor): void
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages([
                'user' => __('Không thể tự xóa vĩnh viễn tài khoản đang đăng nhập.'),
            ]);
        }

        $hasHistory = $user->projects()->withTrashed()->exists()
            || $user->userSubscriptions()->exists()
            || $user->creditPurchases()->exists()
            || $user->aiJobs()->exists()
            || DB::table('blog_posts')->where('author_id', $user->id)->exists();

        if ($hasHistory) {
            throw new ConflictHttpException(
                __('Không thể xóa vĩnh viễn vì tài khoản còn dữ liệu dự án, bài viết hoặc lịch sử giao dịch. Hãy giữ ở thùng rác để bảo toàn đối soát.')
            );
        }

        DB::transaction(function () use ($user): void {
            $this->tokens->revokeAll($user);
            $this->presence->forceOffline($user);

            if ($wallet = $user->creditWallet) {
                $wallet->transactions()->delete();
                $wallet->reservations()->delete();
                $wallet->delete();
            }

            $user->quota()?->delete();
            $user->emailOtps()->delete();
            $user->userNotifications()->delete();
            $user->usageLogs()->delete();
            $user->activityLogs()->delete();

            $user->forceDelete();
        });
    }

    public function revokeSessions(User $user, User $actor, ?int $keepTokenId = null, ?string $ip = null): User
    {
        DB::transaction(function () use ($user, $actor, $keepTokenId, $ip): void {
            if ($user->id === $actor->id && $keepTokenId !== null) {
                $this->tokens->revokeAllExcept($user, $keepTokenId);
            } else {
                $this->tokens->revokeAll($user);
                $this->presence->forceOffline($user);
            }

            $this->recordAudit($actor, $user, 'ADMIN_REVOKE_SESSIONS', $ip);
        });

        return $user->fresh(['quota.currentPlan', 'creditWallet'])
            ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
    }

    public function disableTwoFactor(User $user, User $actor, ?string $ip = null): User
    {
        DB::transaction(function () use ($user, $actor, $ip): void {
            $user->forceFill([
                'two_factor_enabled_at' => null,
                'two_factor_recovery_codes' => null,
            ])->save();

            $this->recordAudit($actor, $user, 'ADMIN_DISABLE_2FA', $ip);
        });

        return $user->fresh(['quota.currentPlan', 'creditWallet'])
            ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
    }

    public function adjustCredits(User $user, int $amount, ?string $reason, User $actor, ?string $ip = null): User
    {
        return $this->creditWalletService->withUserWalletLock($user->id, function () use ($user, $amount, $reason, $actor, $ip): User {
            return DB::transaction(function () use ($user, $amount, $reason, $actor, $ip): User {
                $wallet = CreditWallet::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if ($wallet === null) {
                    $wallet = $this->creditWalletService->getOrCreateWallet($user);
                    $wallet = CreditWallet::query()->where('id', $wallet->id)->lockForUpdate()->firstOrFail();
                }

                $newUsable = (int) $wallet->usable_credits + $amount;
                if ($newUsable < 0) {
                    throw ValidationException::withMessages([
                        'amount' => __('Số dư credit nạp lẻ sau điều chỉnh không thể nhỏ hơn 0 (hiện có :current).', [
                            'current' => (int) $wallet->usable_credits,
                        ]),
                    ]);
                }

                $this->applyWalletCreditDelta($wallet, $amount, 'ADMIN_ADJUST');

                $this->recordAudit($actor, $user, 'ADMIN_ADJUST_CREDITS', $ip, [
                    'amount' => $amount,
                    'reason' => $reason,
                    'usable_credits_after' => $newUsable,
                ]);

                return $user->fresh(['quota.currentPlan', 'creditWallet'])
                    ->loadCount(['projects', 'activeAccessTokens as active_tokens_count']);
            });
        });
    }

    /**
     * @param  list<int>  $ids
     */
    public function bulkAction(array $ids, string $action, User $actor, ?string $ip = null): int
    {
        $filteredIds = array_values(array_filter($ids, fn (int $id) => $id !== $actor->id));
        if ($filteredIds === []) {
            return 0;
        }

        $affected = 0;
        $users = User::withTrashed()->whereIn('id', $filteredIds)->get();

        foreach ($users as $target) {
            match ($action) {
                'activate' => $this->updateStatus($target, User::STATUS_ACTIVE, $actor, $ip),
                'suspend' => $this->updateStatus($target, User::STATUS_SUSPENDED, $actor, $ip),
                'ban' => $this->updateStatus($target, User::STATUS_BANNED, $actor, $ip),
                'delete' => $this->softDeleteUser($target, $actor, $ip),
                'restore' => $this->restoreUser($target, $actor, $ip),
            };
            $affected++;
        }

        return $affected;
    }

    private function assignPlanQuota(User $user, Plan $plan): void
    {
        $now = now();
        $today = $now->toDateString();
        $durationDays = max(1, (int) ($plan->duration_days ?: 30));
        $cycleDays = min(30, $durationDays);
        $isPaidPlan = (float) $plan->price_vnd > 0;
        $previousPlanId = UserQuota::query()->where('user_id', $user->id)->value('current_plan_id');

        if ($isPaidPlan) {
            $hasSameActiveSub = UserSubscription::query()
                ->where('user_id', $user->id)
                ->where('plan_id', $plan->id)
                ->where('payment_status', UserSubscription::STATUS_PAID)
                ->whereNotNull('end_date')
                ->where('end_date', '>', $now)
                ->exists();

            if (! $hasSameActiveSub || (int) $previousPlanId !== (int) $plan->id) {
                UserSubscription::query()
                    ->where('user_id', $user->id)
                    ->where('payment_status', UserSubscription::STATUS_PAID)
                    ->where('end_date', '>', $now)
                    ->update([
                        'payment_status' => UserSubscription::STATUS_EXPIRED,
                        'end_date' => $now,
                    ]);

                UserSubscription::query()->create([
                    'order_code' => 'ADM'.strtoupper(Str::random(10)),
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'amount_paid' => 0,
                    'received_amount' => 0,
                    'payment_method' => 'admin_grant',
                    'payment_status' => UserSubscription::STATUS_PAID,
                    'start_date' => $now,
                    'end_date' => $now->copy()->addDays($durationDays),
                ]);

                if ((int) $previousPlanId !== (int) $plan->id && (int) ($plan->included_video_credits ?? 0) > 0) {
                    $wallet = $this->creditWalletService->getOrCreateWallet($user);
                    $wallet->update(['plan_credits' => (int) $plan->included_video_credits]);
                }
            }
        } else {
            UserSubscription::query()
                ->where('user_id', $user->id)
                ->where('payment_status', UserSubscription::STATUS_PAID)
                ->where('end_date', '>', $now)
                ->update([
                    'payment_status' => UserSubscription::STATUS_EXPIRED,
                    'end_date' => $now,
                ]);
        }

        UserQuota::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'current_plan_id' => $plan->id,
                'cycle_start_date' => $today,
                'cycle_end_date' => $now->copy()->addDays($cycleDays)->toDateString(),
                'last_daily_reset' => $today,
            ]
        );
    }

    private function applyWalletCreditDelta(CreditWallet $wallet, int $amount, string $type): void
    {
        $afterUsable = (int) $wallet->usable_credits + $amount;
        $wallet->update(['usable_credits' => $afterUsable]);

        CreditTransaction::query()->create([
            'wallet_id' => $wallet->id,
            'type' => $type,
            'plan_credits_change' => 0,
            'held_plan_credits_change' => 0,
            'plan_credits_after' => (int) $wallet->plan_credits,
            'held_plan_credits_after' => (int) $wallet->held_plan_credits,
            'usable_credits_change' => $amount,
            'held_credits_change' => 0,
            'usable_credits_after' => $afterUsable,
            'held_credits_after' => (int) $wallet->held_credits,
            'unique_key' => strtolower($type).'_'.$wallet->id.'_'.Str::uuid(),
        ]);
    }

    private function recordAudit(User $actor, User $target, string $action, ?string $ip, array $meta = []): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'project_id' => null,
            'action' => $action,
            'entity_name' => 'users',
            'entity_id' => (string) $target->id,
            'ip_address' => $ip,
            'meta_json' => array_merge($meta, [
                'target_email' => $target->email,
                'actor_email' => $actor->email,
            ]),
        ]);
    }

    /**
     * Tạo chuỗi xu hướng tích luỹ 14 ngày dựa trên biến động thực tế theo ngày.
     *
     * @param  Collection<string, int|string>  $eventsByDay
     * @return list<int>
     */
    private function buildCumulativeSeries(int $currentCount, $eventsByDay, int $days): array
    {
        $running = $currentCount;
        $points = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $dayKey = Carbon::now()->subDays($offset)->toDateString();
            $points[] = max(0, $running);
            $running -= (int) ($eventsByDay[$dayKey] ?? 0);
        }

        return array_reverse($points);
    }

    private function computeWeekOverWeekGrowth(string $column, callable $scope): float
    {
        $now = now();
        $thisWeekStart = $now->copy()->subDays(7);
        $prevWeekStart = $now->copy()->subDays(14);

        $currentQuery = DB::table('users')->where($column, '>=', $thisWeekStart);
        $scope($currentQuery);
        $current = $currentQuery->count();

        $previousQuery = DB::table('users')
            ->where($column, '>=', $prevWeekStart)
            ->where($column, '<', $thisWeekStart);
        $scope($previousQuery);
        $previous = $previousQuery->count();

        if ($previous === 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}

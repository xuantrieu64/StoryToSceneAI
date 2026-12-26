<?php

namespace App\Services\Ai;

use App\Exceptions\QuotaExceededException;
use App\Models\ActivityLog;
use App\Models\AiModel;
use App\Models\Plan;
use App\Models\UsageLog;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Billing\CreditWalletService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiQuotaService
{
    public function __construct(
        private readonly CreditWalletService $creditWalletService,
        private readonly ?ProviderGuardService $providerGuard = null,
        private readonly ?PricingService $pricingService = null,
    ) {}

    /**
     * Lấy hoặc khởi tạo bản ghi hạn mức của người dùng và tự động reset theo ngày / hạ gói khi hết hạn.
     */
    public function resolveQuota(User $user): array
    {
        $quota = UserQuota::with('currentPlan')->firstOrCreate(
            ['user_id' => $user->id],
            [
                'current_plan_id' => $this->resolveDefaultPlanId(),
                'cycle_start_date' => now()->toDateString(),
                'cycle_end_date' => now()->addDays(30)->toDateString(),
                'used_ai_chats' => 0,
                'used_voice_chars' => 0,
                'used_std_images_today' => 0,
                'used_prem_images_today' => 0,
                'last_daily_reset' => now()->toDateString(),
            ]
        );

        $today = now()->toDateString();
        $lastReset = $quota->last_daily_reset?->toDateString();

        if ($lastReset === null || $lastReset < $today) {
            $quota->update([
                'used_ai_chats' => 0,
                'used_std_images_today' => 0,
                'used_prem_images_today' => 0,
                'last_daily_reset' => $today,
            ]);
            $quota->refresh();
        }

        $plan = $quota->currentPlan ?? $this->resolveDefaultPlan();
        $cycleEnd = $quota->cycle_end_date?->toDateString();
        $isPaidPlan = $plan !== null && (float) $plan->price_vnd > 0;
        $hasActivePaidSubscription = $isPaidPlan ? $this->hasActivePaidSubscription($user->id) : false;
        $hasExpiredPaidSubscriptionOnly = $isPaidPlan
            && ! $hasActivePaidSubscription
            && $this->hasAnyPaidSubscription($user->id);

        if ($cycleEnd === null || $cycleEnd < $today || $hasExpiredPaidSubscriptionOnly) {
            $quota = $this->syncCycleOrDowngradeExpiredPlan($user, $quota, $today);
            $plan = $quota->currentPlan ?? $this->resolveDefaultPlan();
        }

        $user->setRelation('quota', $quota);

        $limit = $plan?->daily_ai_chats_limit ?? 10;

        return [
            'quota' => $quota,
            'plan' => $plan,
            'limit' => (int) $limit,
            'used' => (int) $quota->used_ai_chats,
            'remaining' => max(0, (int) $limit - (int) $quota->used_ai_chats),
        ];
    }

    private function syncCycleOrDowngradeExpiredPlan(User $user, UserQuota $quota, string $today): UserQuota
    {
        return $this->creditWalletService->withUserWalletLock($user->id, function () use ($user, $quota, $today): UserQuota {
            /** @var UserQuota $lockedQuota */
            $lockedQuota = UserQuota::with('currentPlan')->where('id', $quota->id)->lockForUpdate()->firstOrFail();
            $currentPlan = $lockedQuota->currentPlan ?? $this->resolveDefaultPlan();
            $now = CarbonImmutable::now();

            /** @var UserSubscription|null $activePaidSub */
            $activePaidSub = UserSubscription::query()
                ->with('plan')
                ->where('user_id', $user->id)
                ->where('payment_status', UserSubscription::STATUS_PAID)
                ->whereNotNull('end_date')
                ->where('end_date', '>', $now)
                ->orderByDesc('end_date')
                ->lockForUpdate()
                ->first();

            if ($activePaidSub !== null && $activePaidSub->plan !== null) {
                $activePlan = $activePaidSub->plan;
                $previousCycleEnd = $lockedQuota->cycle_end_date?->toDateString() ?? $today;
                $subEnd = CarbonImmutable::instance($activePaidSub->end_date);
                $cycleDays = min(30, max(1, (int) ($activePlan->duration_days ?: 30)));
                $nextCycleEnd = CarbonImmutable::parse($today)->addDays($cycleDays);
                $cappedCycleEnd = $nextCycleEnd->greaterThan($subEnd) ? $subEnd : $nextCycleEnd;

                $lockedQuota->update([
                    'current_plan_id' => $activePlan->id,
                    'used_voice_chars' => 0,
                    'cycle_start_date' => $today,
                    'cycle_end_date' => $cappedCycleEnd->toDateString(),
                ]);

                if ((int) $activePlan->included_video_credits > 0) {
                    $rolloverKey = sprintf('plan_cycle_rollover_sub_%d_prev_%s', $activePaidSub->id, $previousCycleEnd);
                    $this->creditWalletService->grantCycleRolloverCreditsInTransaction($user, $activePlan, $rolloverKey);

                    if ($user->relationLoaded('creditWallet')) {
                        $user->creditWallet?->refresh();
                    }
                }

                return $lockedQuota->fresh(['currentPlan']);
            }

            $freePlan = $this->resolveDefaultPlan();
            $wasPaidPlan = $currentPlan !== null && (float) $currentPlan->price_vnd > 0;
            $previousCycleEnd = $lockedQuota->cycle_end_date?->toDateString() ?? $today;

            $lockedQuota->update([
                'current_plan_id' => $freePlan?->id,
                'used_voice_chars' => 0,
                'cycle_start_date' => $today,
                'cycle_end_date' => $now->addDays(30)->toDateString(),
            ]);

            if ($wasPaidPlan) {
                $expiredUniqueKey = sprintf('plan_expired_user_%d_cycle_%s', $user->id, $previousCycleEnd);
                $this->creditWalletService->expirePlanCreditsInTransaction($user, $expiredUniqueKey);

                if ($user->relationLoaded('creditWallet')) {
                    $user->creditWallet?->refresh();
                }

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'subscription.plan_expired',
                    'entity_name' => 'user_quotas',
                    'entity_id' => (string) $lockedQuota->id,
                    'meta_json' => [
                        'previous_plan_code' => $currentPlan->code,
                        'downgraded_to' => $freePlan?->code ?? 'free',
                        'previous_cycle_end' => $previousCycleEnd,
                    ],
                ]);
            }

            return $lockedQuota->fresh(['currentPlan']);
        });
    }

    private function hasActivePaidSubscription(int $userId): bool
    {
        return UserSubscription::query()
            ->where('user_id', $userId)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->whereNotNull('end_date')
            ->where('end_date', '>', now())
            ->exists();
    }

    private function hasAnyPaidSubscription(int $userId): bool
    {
        return UserSubscription::query()
            ->where('user_id', $userId)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->exists();
    }

    /**
     * Kiểm tra lượt AI Chat còn lại trong ngày (theo plans.daily_ai_chats_limit).
     * Quy ước: >0 kiểm tra theo hạn mức ngày; =0 khóa tính năng chat; =-1 không giới hạn.
     */
    public function ensureCanChat(User $user): array
    {
        $info = $this->resolveQuota($user);

        if ($info['limit'] === 0) {
            throw new QuotaExceededException(
                "Gói {$info['plan']?->name} hiện không hỗ trợ AI Chat. Vui lòng nâng cấp gói để sử dụng."
            );
        }

        if ($info['limit'] > 0 && $info['used'] >= $info['limit']) {
            throw new QuotaExceededException(
                "Bạn đã sử dụng hết {$info['limit']} lượt AI Chat trong ngày của gói {$info['plan']?->name}. Vui lòng nâng cấp gói hoặc quay lại vào ngày mai."
            );
        }

        return $info;
    }

    /**
     * Trừ 1 lượt AI Chat sau khi AI sinh câu trả lời thành công và ghi chi phí gốc vào ai_usage_logs (0 Credit user).
     */
    public function consumeChatTurn(User $user, ?int $projectId = null, array $meta = []): array
    {
        return DB::transaction(function () use ($user, $projectId, $meta) {
            $info = $this->ensureCanChat($user);
            /** @var UserQuota $quota */
            $quota = UserQuota::where('id', $info['quota']->id)->lockForUpdate()->firstOrFail();

            if ($info['limit'] > 0 && $quota->used_ai_chats >= $info['limit']) {
                throw new QuotaExceededException(
                    "Bạn đã sử dụng hết {$info['limit']} lượt AI Chat trong ngày."
                );
            }

            $quota->increment('used_ai_chats');
            $quota->refresh();

            UsageLog::create([
                'user_id' => $user->id,
                'project_id' => $projectId,
                'resource_type' => 'ai_chat',
                'amount' => 1,
                'unique_key' => (string) Str::uuid(),
                'meta_json' => $meta,
                'created_at' => now(),
            ]);

            if (Schema::hasTable('ai_usage_logs')) {
                $guard = $this->providerGuard ?? app(ProviderGuardService::class);
                $pricing = $this->pricingService ?? app(PricingService::class);
                $chatModel = $guard->resolveTaskModel(AiModel::TASK_CHAT, is_string($meta['model'] ?? null) ? $meta['model'] : null, 'gemini');
                $providerCostVnd = $chatModel ? $pricing->estimateBreakdown($chatModel, 1)['provider_cost_vnd'] : 0.0;

                $guard->recordUsageSuccess([
                    'user_id' => $user->id,
                    'project_id' => $projectId,
                    'provider_id' => $chatModel?->provider_id,
                    'provider_name' => $chatModel?->provider?->provider_name ?? 'gemini',
                    'model_id' => $chatModel?->id,
                    'task_type' => AiModel::TASK_CHAT,
                    'credits_charged' => 0,
                    'provider_cost_vnd' => $providerCostVnd,
                ]);
            }

            return [
                'plan_code' => $info['plan']?->code ?? 'free',
                'plan_name' => $info['plan']?->name ?? 'Miễn phí',
                'daily_ai_chats_limit' => $info['limit'],
                'used_ai_chats' => (int) $quota->used_ai_chats,
                'remaining_ai_chats' => $info['limit'] < 0 ? PHP_INT_MAX : max(0, $info['limit'] - (int) $quota->used_ai_chats),
            ];
        });
    }

    public function formatQuotaSummary(User $user): array
    {
        $info = $this->resolveQuota($user);

        return [
            'plan_code' => $info['plan']?->code ?? 'free',
            'plan_name' => $info['plan']?->name ?? 'Miễn phí',
            'daily_ai_chats_limit' => $info['limit'],
            'used_ai_chats' => $info['used'],
            'remaining_ai_chats' => $info['remaining'],
        ];
    }

    public function ensureCanGenerateImage(User $user, string $tier): array
    {
        $info = $this->resolveQuota($user);
        $plan = $info['plan'];
        $quota = $info['quota'];

        $isPremium = $tier === 'premium';
        $limit = $isPremium
            ? (int) ($plan?->daily_prem_images_limit ?? 0)
            : (int) ($plan?->daily_std_images_limit ?? 5);
        $used = $isPremium
            ? (int) $quota->used_prem_images_today
            : (int) $quota->used_std_images_today;

        if ($limit <= 0) {
            throw new QuotaExceededException(
                $isPremium
                    ? "Gói {$plan?->name} không bao gồm lượt tạo ảnh Cao cấp. Vui lòng nâng cấp gói hoặc chọn chất lượng Thường."
                    : "Gói {$plan?->name} không hỗ trợ tạo ảnh."
            );
        }

        if ($used >= $limit) {
            $tierLabel = $isPremium ? 'Cao cấp' : 'Thường';
            throw new QuotaExceededException(
                "Bạn đã sử dụng hết {$limit} lượt tạo ảnh {$tierLabel} hôm nay của gói {$plan?->name}."
            );
        }

        return [
            'quota' => $quota,
            'plan' => $plan,
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
        ];
    }

    public function consumeImageTurn(
        User $user,
        string $tier,
        ?int $projectId = null,
        array $meta = [],
        ?string $uniqueKey = null,
        ?string $aiJobId = null
    ): array {
        return DB::transaction(function () use ($user, $tier, $projectId, $uniqueKey, $aiJobId) {
            $resolvedKey = $uniqueKey ?: (string) Str::uuid();

            // Chống trừ trùng nếu job chạy lại với cùng unique_key
            if (UsageLog::where('unique_key', $resolvedKey)->exists()) {
                return $this->formatImageQuotaSummary($user);
            }

            $info = $this->ensureCanGenerateImage($user, $tier);
            /** @var UserQuota $quota */
            $quota = UserQuota::where('id', $info['quota']->id)->lockForUpdate()->firstOrFail();

            $column = $tier === 'premium' ? 'used_prem_images_today' : 'used_std_images_today';
            if ((int) $quota->{$column} >= $info['limit']) {
                throw new QuotaExceededException('Bạn đã hết lượt tạo ảnh hôm nay.');
            }

            $quota->increment($column);
            $quota->refresh();

            UsageLog::create([
                'user_id' => $user->id,
                'project_id' => $projectId,
                'resource_type' => $tier === 'premium' ? 'prem_image' : 'std_image',
                'amount' => 1,
                'ai_job_id' => $aiJobId,
                'unique_key' => $resolvedKey,
                'created_at' => now(),
            ]);

            return $this->formatImageQuotaSummary($user);
        });
    }

    public function formatImageQuotaSummary(User $user): array
    {
        $info = $this->resolveQuota($user);
        $plan = $info['plan'];
        $quota = $info['quota'];

        $stdLimit = (int) ($plan?->daily_std_images_limit ?? 5);
        $premLimit = (int) ($plan?->daily_prem_images_limit ?? 0);
        $stdUsed = (int) $quota->used_std_images_today;
        $premUsed = (int) $quota->used_prem_images_today;

        return [
            'plan_code' => $plan?->code ?? 'free',
            'plan_name' => $plan?->name ?? 'Miễn phí',
            'standard' => [
                'limit' => $stdLimit,
                'used' => $stdUsed,
                'remaining' => max(0, $stdLimit - $stdUsed),
            ],
            'premium' => [
                'limit' => $premLimit,
                'used' => $premUsed,
                'remaining' => max(0, $premLimit - $premUsed),
            ],
        ];
    }

    public function ensureCanGenerateVoice(User $user, int $requiredChars = 1): array
    {
        $info = $this->resolveQuota($user);
        $plan = $info['plan'];
        $quota = $info['quota'];

        $limit = (int) ($plan?->voice_chars_per_cycle ?? 0);
        $used = (int) $quota->used_voice_chars;
        $remaining = max(0, $limit - $used);

        if ($limit <= 0) {
            throw new QuotaExceededException(
                "Gói {$plan?->name} không bao gồm định mức ký tự lồng tiếng. Vui lòng nâng cấp gói Basic hoặc Pro để sử dụng."
            );
        }

        if ($remaining < $requiredChars) {
            throw new QuotaExceededException(
                'Bạn chỉ còn '.number_format($remaining, 0, ',', '.').'/'.number_format($limit, 0, ',', '.')." ký tự lồng tiếng trong chu kỳ này của gói {$plan?->name}. Vui lòng nâng cấp gói hoặc chờ chu kỳ mới."
            );
        }

        return [
            'quota' => $quota,
            'plan' => $plan,
            'limit' => $limit,
            'used' => $used,
            'remaining' => $remaining,
        ];
    }

    public function consumeVoiceChars(
        User $user,
        int $chars,
        ?int $projectId = null,
        ?string $uniqueKey = null,
        ?string $aiJobId = null
    ): array {
        if ($chars <= 0) {
            return $this->formatVoiceQuotaSummary($user);
        }

        return DB::transaction(function () use ($user, $chars, $projectId, $uniqueKey, $aiJobId) {
            $resolvedKey = $uniqueKey ?: (string) Str::uuid();

            // Chống trừ trùng nếu job chạy lại với cùng unique_key
            if (UsageLog::where('unique_key', $resolvedKey)->exists()) {
                return $this->formatVoiceQuotaSummary($user);
            }

            $info = $this->ensureCanGenerateVoice($user, $chars);
            /** @var UserQuota $quota */
            $quota = UserQuota::where('id', $info['quota']->id)->lockForUpdate()->firstOrFail();

            if (((int) $quota->used_voice_chars + $chars) > $info['limit']) {
                throw new QuotaExceededException('Không đủ ký tự lồng tiếng còn lại trong chu kỳ.');
            }

            $quota->increment('used_voice_chars', $chars);
            $quota->refresh();

            UsageLog::create([
                'user_id' => $user->id,
                'project_id' => $projectId,
                'resource_type' => 'voice_chars',
                'amount' => $chars,
                'ai_job_id' => $aiJobId,
                'unique_key' => $resolvedKey,
                'created_at' => now(),
            ]);

            return $this->formatVoiceQuotaSummary($user);
        });
    }

    public function formatVoiceQuotaSummary(User $user): array
    {
        $info = $this->resolveQuota($user);
        $plan = $info['plan'];
        $quota = $info['quota'];

        $limit = (int) ($plan?->voice_chars_per_cycle ?? 0);
        $used = (int) $quota->used_voice_chars;

        return [
            'plan_code' => $plan?->code ?? 'free',
            'plan_name' => $plan?->name ?? 'Miễn phí',
            'voice_chars_per_cycle' => $limit,
            'used_voice_chars' => $used,
            'remaining_voice_chars' => max(0, $limit - $used),
            'cycle_start_date' => $quota->cycle_start_date?->toDateString(),
            'cycle_end_date' => $quota->cycle_end_date?->toDateString(),
        ];
    }

    private function resolveDefaultPlan(): Plan
    {
        $existing = Plan::whereRaw('LOWER(code) = ?', ['free'])->first()
            ?? Plan::orderBy('price_vnd')->first();

        if ($existing !== null) {
            return $existing;
        }

        // Phòng trường hợp môi trường mới chưa chạy PlanSeeder: tự khởi tạo gói Free mặc định tránh lỗi NOT NULL current_plan_id
        return Plan::firstOrCreate(
            ['code' => 'free'],
            [
                'name' => 'Miễn phí',
                'price_vnd' => 0,
                'duration_days' => 0,
                'max_active_projects' => 1,
                'max_story_words' => 10000,
                'max_script_chars' => 50000,
                'daily_ai_chats_limit' => 10,
                'daily_std_images_limit' => 5,
                'daily_prem_images_limit' => 0,
                'voice_chars_per_cycle' => 3000,
                'included_video_credits' => 30,
                'is_active' => true,
            ]
        );
    }

    private function resolveDefaultPlanId(): int
    {
        return $this->resolveDefaultPlan()->id;
    }
}

<?php

namespace App\Services\Ai;

use App\Exceptions\QuotaExceededException;
use App\Models\Plan;
use App\Models\UsageLog;
use App\Models\User;
use App\Models\UserQuota;
use Illuminate\Support\Facades\DB;

class AiQuotaService
{
    /**
     * Lấy hoặc khởi tạo bản ghi hạn mức của người dùng và tự động reset theo ngày.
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
        $limit = $plan?->daily_ai_chats_limit ?? 10;

        return [
            'quota' => $quota,
            'plan' => $plan,
            'limit' => (int) $limit,
            'used' => (int) $quota->used_ai_chats,
            'remaining' => max(0, (int) $limit - (int) $quota->used_ai_chats),
        ];
    }

    /**
     * Kiểm tra lượt AI Chat còn lại trong ngày (theo plans.daily_ai_chats_limit).
     */
    public function ensureCanChat(User $user): array
    {
        $info = $this->resolveQuota($user);

        if ($info['limit'] > 0 && $info['used'] >= $info['limit']) {
            throw new QuotaExceededException(
                "Bạn đã sử dụng hết {$info['limit']} lượt AI Chat trong ngày của gói {$info['plan']?->name}. Vui lòng nâng cấp gói hoặc quay lại vào ngày mai."
            );
        }

        return $info;
    }

    /**
     * Trừ 1 lượt AI Chat sau khi AI sinh câu trả lời thành công.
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
                'unique_key' => (string) \Illuminate\Support\Str::uuid(),
                'meta_json' => $meta,
                'created_at' => now(),
            ]);

            return [
                'plan_code' => $info['plan']?->code ?? 'free',
                'plan_name' => $info['plan']?->name ?? 'Miễn phí',
                'daily_ai_chats_limit' => $info['limit'],
                'used_ai_chats' => (int) $quota->used_ai_chats,
                'remaining_ai_chats' => max(0, $info['limit'] - (int) $quota->used_ai_chats),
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

    public function consumeImageTurn(User $user, string $tier, ?int $projectId = null, array $meta = []): array
    {
        return DB::transaction(function () use ($user, $tier, $projectId, $meta) {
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
                'unique_key' => (string) \Illuminate\Support\Str::uuid(),
                'meta_json' => $meta,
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

    private function resolveDefaultPlan(): ?Plan
    {
        return Plan::whereRaw('LOWER(code) = ?', ['free'])->first()
            ?? Plan::orderBy('price_vnd')->first();
    }

    private function resolveDefaultPlanId(): ?int
    {
        return $this->resolveDefaultPlan()?->id;
    }
}

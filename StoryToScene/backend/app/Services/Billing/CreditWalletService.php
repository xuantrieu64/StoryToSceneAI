<?php

namespace App\Services\Billing;

use App\Exceptions\QuotaExceededException;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Ai\PricingService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreditWalletService
{
    public const VIDEO_CREDITS_PER_SHOT = 10;

    public const DEFAULT_FREE_TRIAL_CREDITS = 30;

    private const RESERVATION_TTL_MINUTES = 60;

    public function getOrCreateWallet(User $user): CreditWallet
    {
        return CreditWallet::firstOrCreate(
            ['user_id' => $user->id],
            [
                'plan_credits' => 0,
                'held_plan_credits' => 0,
                'usable_credits' => 0,
                'held_credits' => 0,
            ]
        );
    }

    /**
     * Cấp 30 Điểm tạo video trải nghiệm lần đầu khi xác minh email hoặc đăng nhập Google lần đầu.
     */
    public function grantFreeTrialCredits(User $user, ?string $uniqueKey = null): CreditWallet
    {
        $resolvedKey = $uniqueKey ?: "free_trial_grant_user_{$user->id}";

        return $this->withUserWalletLock($user->id, function () use ($user, $resolvedKey): CreditWallet {
            $wallet = $this->lockOrCreateWalletForUser($user->id);

            if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                return $wallet;
            }

            $freePlan = Plan::whereRaw('LOWER(code) = ?', ['free'])->first();
            $grantAmount = (int) ($freePlan?->included_video_credits ?? self::DEFAULT_FREE_TRIAL_CREDITS);
            if ($grantAmount <= 0) {
                $grantAmount = self::DEFAULT_FREE_TRIAL_CREDITS;
            }

            $newPlanCredits = (int) $wallet->plan_credits + $grantAmount;
            $wallet->update(['plan_credits' => $newPlanCredits]);

            $this->recordTransaction($wallet, [
                'type' => 'FREE_TRIAL_GRANT',
                'plan_credits_change' => $grantAmount,
                'held_plan_credits_change' => 0,
                'usable_credits_change' => 0,
                'held_credits_change' => 0,
                'unique_key' => $resolvedKey,
            ]);

            return $wallet->fresh();
        });
    }

    /**
     * Cấp hoặc làm mới quỹ Điểm tạo video theo gói (PLAN_UPGRADE / PLAN_CYCLE_RESET),
     * giữ nguyên toàn bộ usable_credits (điểm nạp lẻ) của người dùng.
     */
    public function grantPlanCredits(
        User $user,
        Plan $plan,
        string $transactionType = 'PLAN_UPGRADE',
        ?string $uniqueKey = null,
        bool $resetQuotaCycle = true
    ): CreditWallet {
        $resolvedKey = $uniqueKey ?: sprintf(
            '%s_user_%d_plan_%s_%s',
            strtolower($transactionType),
            $user->id,
            $plan->code,
            Str::uuid()
        );

        return $this->withUserWalletLock($user->id, function () use ($user, $plan, $transactionType, $resolvedKey, $resetQuotaCycle): CreditWallet {
            $wallet = $this->lockOrCreateWalletForUser($user->id);

            if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                return $wallet;
            }

            $targetPlanCredits = max(0, (int) $plan->included_video_credits);
            $deltaPlanCredits = $targetPlanCredits - (int) $wallet->plan_credits;

            $wallet->update([
                'plan_credits' => $targetPlanCredits,
            ]);

            if ($resetQuotaCycle) {
                $today = now()->toDateString();
                $durationDays = max(1, (int) ($plan->duration_days ?: 30));

                UserQuota::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'current_plan_id' => $plan->id,
                        'cycle_start_date' => $today,
                        'cycle_end_date' => now()->addDays($durationDays)->toDateString(),
                        'used_voice_chars' => 0,
                        'last_daily_reset' => $today,
                    ]
                );
            }

            $this->recordTransaction($wallet, [
                'type' => $transactionType,
                'plan_credits_change' => $deltaPlanCredits,
                'held_plan_credits_change' => 0,
                'usable_credits_change' => 0,
                'held_credits_change' => 0,
                'unique_key' => $resolvedKey,
            ]);

            return $wallet->fresh();
        });
    }

    /**
     * Cộng điểm nạp lẻ từ gói credit_packages vào ngăn usable_credits (tích lũy vĩnh viễn).
     */
    public function addPurchasedCredits(
        User $user,
        int $amount,
        ?int $creditPurchaseId = null,
        ?string $uniqueKey = null
    ): CreditWallet {
        return $this->withUserWalletLock($user->id, function () use ($user, $amount, $creditPurchaseId, $uniqueKey): CreditWallet {
            return $this->addPurchasedCreditsInTransaction($user, $amount, $creditPurchaseId, $uniqueKey);
        });
    }

    /**
     * Cộng điểm nạp lẻ bên trong transaction đã khóa ví (`withUserWalletLock`).
     */
    public function addPurchasedCreditsInTransaction(
        User $user,
        int $amount,
        ?int $creditPurchaseId = null,
        ?string $uniqueKey = null
    ): CreditWallet {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Số điểm nạp phải lớn hơn 0.');
        }

        $resolvedKey = $uniqueKey ?: sprintf('purchase_user_%d_%s', $user->id, $creditPurchaseId ?? Str::uuid());
        $wallet = $this->lockOrCreateWalletForUser($user->id);

        if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
            return $wallet;
        }

        $wallet->update([
            'usable_credits' => (int) $wallet->usable_credits + $amount,
        ]);

        $this->recordTransaction($wallet, [
            'credit_purchase_id' => $creditPurchaseId,
            'type' => 'PURCHASE',
            'plan_credits_change' => 0,
            'held_plan_credits_change' => 0,
            'usable_credits_change' => $amount,
            'held_credits_change' => 0,
            'unique_key' => $resolvedKey,
        ]);

        return $wallet->fresh();
    }

    /**
     * Cộng dồn Điểm tạo video của gói vào `plan_credits` và cập nhật `user_quotas`
     * bên trong transaction đã khóa ví (`withUserWalletLock`) — dùng cho thanh toán gói (gia hạn / nâng cấp).
     */
    public function applySubscriptionPlanInTransaction(
        User $user,
        Plan $plan,
        string $transactionType,
        string $uniqueKey,
        CarbonInterface $cycleStart,
        CarbonInterface $cycleEnd
    ): CreditWallet {
        $wallet = $this->lockOrCreateWalletForUser($user->id);

        if (CreditTransaction::where('unique_key', $uniqueKey)->exists()) {
            return $wallet;
        }

        $addedPlanCredits = max(0, (int) $plan->included_video_credits);
        $cycleStartImmutable = CarbonImmutable::instance($cycleStart);
        $cycleEndImmutable = CarbonImmutable::instance($cycleEnd);
        $maxVoiceCycleEnd = $cycleStartImmutable->addDays(30);
        $voiceCycleEnd = $cycleEndImmutable->greaterThan($maxVoiceCycleEnd)
            ? $maxVoiceCycleEnd
            : $cycleEndImmutable;

        $wallet->update([
            'plan_credits' => (int) $wallet->plan_credits + $addedPlanCredits,
        ]);

        UserQuota::updateOrCreate(
            ['user_id' => $user->id],
            [
                'current_plan_id' => $plan->id,
                'cycle_start_date' => $cycleStartImmutable->toDateString(),
                'cycle_end_date' => $voiceCycleEnd->toDateString(),
                'used_voice_chars' => 0,
                'last_daily_reset' => now()->toDateString(),
            ]
        );

        $this->recordTransaction($wallet, [
            'type' => $transactionType,
            'plan_credits_change' => $addedPlanCredits,
            'held_plan_credits_change' => 0,
            'usable_credits_change' => 0,
            'held_credits_change' => 0,
            'unique_key' => $uniqueKey,
        ]);

        return $wallet->fresh();
    }

    /**
     * Thu hồi toàn bộ `plan_credits` khi gói trả phí hết hạn, giữ nguyên `usable_credits` (điểm nạp lẻ).
     */
    public function expirePlanCredits(User $user, ?string $uniqueKey = null): CreditWallet
    {
        $resolvedKey = $uniqueKey ?: sprintf('plan_expired_user_%d_%s', $user->id, now()->toDateString());

        return $this->withUserWalletLock($user->id, function () use ($user, $resolvedKey): CreditWallet {
            return $this->expirePlanCreditsInTransaction($user, $resolvedKey);
        });
    }

    /**
     * Thu hồi `plan_credits` hết hạn bên trong transaction đã khóa ví (`withUserWalletLock`).
     */
    public function expirePlanCreditsInTransaction(User $user, string $uniqueKey): CreditWallet
    {
        $wallet = $this->lockOrCreateWalletForUser($user->id);

        if (CreditTransaction::where('unique_key', $uniqueKey)->exists()) {
            return $wallet;
        }

        $expiredPlanCredits = max(0, (int) $wallet->plan_credits);
        if ($expiredPlanCredits === 0) {
            return $wallet;
        }

        $wallet->update([
            'plan_credits' => 0,
        ]);

        $this->recordTransaction($wallet, [
            'type' => 'PLAN_EXPIRED',
            'plan_credits_change' => -$expiredPlanCredits,
            'held_plan_credits_change' => 0,
            'usable_credits_change' => 0,
            'held_credits_change' => 0,
            'unique_key' => $uniqueKey,
        ]);

        return $wallet->fresh();
    }

    /**
     * Cộng thêm Điểm tạo video định kỳ 30 ngày cho gói nhiều tháng đang còn hiệu lực (idempotent theo unique_key).
     */
    public function grantCycleRolloverCreditsInTransaction(User $user, Plan $plan, string $uniqueKey): CreditWallet
    {
        $wallet = $this->lockOrCreateWalletForUser($user->id);

        if (CreditTransaction::where('unique_key', $uniqueKey)->exists()) {
            return $wallet;
        }

        $addedPlanCredits = max(0, (int) $plan->included_video_credits);
        if ($addedPlanCredits <= 0) {
            return $wallet;
        }

        $wallet->update([
            'plan_credits' => (int) $wallet->plan_credits + $addedPlanCredits,
        ]);

        $this->recordTransaction($wallet, [
            'type' => 'PLAN_RENEW',
            'plan_credits_change' => $addedPlanCredits,
            'held_plan_credits_change' => 0,
            'usable_credits_change' => 0,
            'held_credits_change' => 0,
            'unique_key' => $uniqueKey,
        ]);

        return $wallet->fresh();
    }

    /**
     * Tính toán số cú máy tối đa có thể tạo video trong batch dựa trên số dư khả dụng (Tình huống 3).
     *
     * @return array{available_credits: int, allowed_shots: int, skipped_shots: int, required_credits: int, credits_per_shot: int}
     */
    public function calculateBatchAllowance(
        User $user,
        int $requestedShots,
        int $creditsPerShot = self::VIDEO_CREDITS_PER_SHOT
    ): array {
        $wallet = $this->getOrCreateWallet($user);
        $unitCost = max(1, $creditsPerShot);
        $availableCredits = $wallet->availableCredits();
        $allowedShots = min(max(0, $requestedShots), intdiv($availableCredits, $unitCost));
        $skippedShots = max(0, $requestedShots - $allowedShots);

        return [
            'available_credits' => $availableCredits,
            'allowed_shots' => $allowedShots,
            'skipped_shots' => $skippedShots,
            'required_credits' => $allowedShots * $unitCost,
            'credits_per_shot' => $unitCost,
        ];
    }

    /**
     * Tính chi phí điểm cho 1 cú máy theo cấu hình model, thời lượng và lip-sync.
     */
    public function calculateModelShotCost(AiModel $model, float $durationSeconds, bool $lipSync = false): int
    {
        $unit = strtolower(trim((string) $model->pricing_unit));
        $quantity = match ($unit) {
            'per_second' => max(1.0, (float) ceil(max(0.1, $durationSeconds))),
            'per_5s' => max(1.0, $durationSeconds),
            default => 1,
        };

        return app(PricingService::class)->estimateCredits($model, $quantity, $lipSync);
    }

    /**
     * Tính số cú máy tối đa có thể chạy khi mỗi cú máy có thể dùng model và đơn giá khác nhau.
     *
     * @param  array<int, int>  $shotCosts
     * @return array{available_credits: int, allowed_count: int, skipped_count: int, required_credits: int}
     */
    public function calculateDynamicBatchAllowance(User $user, array $shotCosts): array
    {
        $wallet = $this->getOrCreateWallet($user);
        $availableCredits = $wallet->availableCredits();
        $allowedCount = 0;
        $requiredCredits = 0;

        foreach ($shotCosts as $cost) {
            $normalizedCost = max(0, (int) $cost);
            if (($requiredCredits + $normalizedCost) > $availableCredits) {
                break;
            }
            $requiredCredits += $normalizedCost;
            $allowedCount++;
        }

        return [
            'available_credits' => $availableCredits,
            'allowed_count' => $allowedCount,
            'skipped_count' => max(0, count($shotCosts) - $allowedCount),
            'required_credits' => $requiredCredits,
        ];
    }

    /**
     * Gia hạn thời gian giữ cọc khi job video vẫn đang được external provider xử lý.
     */
    public function extendReservationExpiry(CreditReservation $reservation, int $minutes = self::RESERVATION_TTL_MINUTES): CreditReservation
    {
        if ($reservation->status !== 'holding') {
            return $reservation;
        }

        $nextExpiry = now()->addMinutes(max(5, $minutes));
        if ($reservation->expires_at === null || $reservation->expires_at->lessThan($nextExpiry)) {
            $reservation->update(['expires_at' => $nextExpiry]);
        }

        return $reservation->fresh() ?? $reservation;
    }

    /**
     * Đảm bảo phiếu đặt cọc đang ở trạng thái `holding` và đủ Điểm trước khi gọi API tạo video bên ngoài.
     * Nếu phiếu đã bị `credits:reconcile-expired` thu hồi (`released`) do hàng đợi quá 60 phút,
     * thực hiện giữ lại Điểm trong lock trước khi tốn chi phí gọi API & upload file.
     */
    public function ensureActiveHoldingReservation(
        User $user,
        AiJob $aiJob,
        ?CreditReservation $reservation,
        int $requiredShotCost,
        int $preferredTotalCost,
        string $attemptSuffix
    ): CreditReservation {
        if ($requiredShotCost <= 0) {
            throw new \InvalidArgumentException('Số điểm tối thiểu cần giữ phải lớn hơn 0.');
        }

        if ($reservation === null) {
            throw new \RuntimeException('Không tìm thấy phiếu đặt cọc Điểm cho tác vụ tạo video.');
        }

        return $this->withUserWalletLock($user->id, function () use (
            $user,
            $aiJob,
            $reservation,
            $requiredShotCost,
            $preferredTotalCost,
            $attemptSuffix
        ): CreditReservation {
            /** @var CreditReservation $lockedReservation */
            $lockedReservation = CreditReservation::where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            /** @var CreditWallet $wallet */
            $wallet = $this->lockOrCreateWalletForUser($user->id);

            $nextExpiry = now()->addMinutes(self::RESERVATION_TTL_MINUTES);

            if ($lockedReservation->status === 'holding') {
                if ((int) $lockedReservation->held_amount < $requiredShotCost) {
                    throw new QuotaExceededException(
                        "Số điểm đang tạm giữ không đủ để tạo tiếp cú máy (cần {$requiredShotCost} Điểm, còn {$lockedReservation->held_amount} Điểm)."
                    );
                }

                if ($lockedReservation->expires_at === null || $lockedReservation->expires_at->lessThan($nextExpiry)) {
                    $lockedReservation->update(['expires_at' => $nextExpiry]);
                }

                return $lockedReservation->fresh();
            }

            if ($lockedReservation->status !== 'released') {
                throw new \RuntimeException('Phiếu tạm giữ Điểm không còn khả dụng để tiếp tục tạo video.');
            }

            $planAvailable = (int) $wallet->plan_credits;
            $purchasedAvailable = (int) $wallet->usable_credits;
            $totalAvailable = $planAvailable + $purchasedAvailable;

            if ($totalAvailable < $requiredShotCost) {
                throw new QuotaExceededException(
                    "Phiếu đặt cọc đã hết hạn khi chờ hàng đợi và số dư hiện tại không đủ để giữ lại ({$requiredShotCost} Điểm, hiện còn {$totalAvailable} Điểm)."
                );
            }

            $reholdAmount = min(max($requiredShotCost, $preferredTotalCost), $totalAvailable);
            $fromPlan = min($reholdAmount, $planAvailable);
            $fromPurchased = $reholdAmount - $fromPlan;

            $wallet->update([
                'plan_credits' => $planAvailable - $fromPlan,
                'held_plan_credits' => (int) $wallet->held_plan_credits + $fromPlan,
                'usable_credits' => $purchasedAvailable - $fromPurchased,
                'held_credits' => (int) $wallet->held_credits + $fromPurchased,
            ]);

            $lockedReservation->update([
                'held_amount' => $reholdAmount,
                'held_plan_amount' => $fromPlan,
                'held_purchased_amount' => $fromPurchased,
                'status' => 'holding',
                'expires_at' => $nextExpiry,
                'finished_at' => null,
            ]);

            $resolvedKey = "rehold_job_{$aiJob->id}_res_{$lockedReservation->id}_{$attemptSuffix}";
            if (! CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                $this->recordTransaction($wallet, [
                    'reservation_id' => $lockedReservation->id,
                    'type' => 'HOLD',
                    'plan_credits_change' => -$fromPlan,
                    'held_plan_credits_change' => $fromPlan,
                    'usable_credits_change' => -$fromPurchased,
                    'held_credits_change' => $fromPurchased,
                    'unique_key' => $resolvedKey,
                ]);
            }

            return $lockedReservation->fresh();
        });
    }

    /**
     * Thu hồi các phiếu giữ cọc đã quá hạn `expires_at` để tránh kẹt điểm người dùng.
     */
    public function reconcileExpiredReservations(): int
    {
        $expired = CreditReservation::query()
            ->where('status', 'holding')
            ->where('expires_at', '<', now())
            ->get();

        $releasedCount = 0;
        foreach ($expired as $reservation) {
            $this->releaseVideoReservation($reservation, "expire_release_res_{$reservation->id}");
            $releasedCount++;
        }

        return $releasedCount;
    }

    /**
     * Đặt cọc Credit dùng chung cho mọi tác vụ (portrait, frame, tts, video, export).
     * Luôn ưu tiên trừ plan_credits trước, hết mới trừ usable_credits.
     */
    public function reserveCredits(
        User $user,
        string $aiJobId,
        int $amount,
        string $taskType = AiModel::TASK_VIDEO,
        ?string $uniqueKey = null
    ): CreditReservation {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Số điểm đặt cọc phải lớn hơn 0.');
        }

        $resolvedKey = $uniqueKey ?: "reserve_job_{$aiJobId}";

        return $this->withUserWalletLock($user->id, function () use ($user, $aiJobId, $amount, $taskType, $resolvedKey): CreditReservation {
            $wallet = $this->lockOrCreateWalletForUser($user->id);

            if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                return CreditReservation::where('ai_job_id', $aiJobId)->firstOrFail();
            }

            $planAvailable = (int) $wallet->plan_credits;
            $purchasedAvailable = (int) $wallet->usable_credits;
            $totalAvailable = $planAvailable + $purchasedAvailable;

            if ($totalAvailable < $amount) {
                throw new QuotaExceededException(
                    "Không đủ Điểm (cần {$amount} Điểm, hiện còn {$totalAvailable} Điểm). Vui lòng nâng cấp gói hoặc nạp thêm Credit."
                );
            }

            $fromPlan = min($amount, $planAvailable);
            $fromPurchased = $amount - $fromPlan;

            $wallet->update([
                'plan_credits' => $planAvailable - $fromPlan,
                'held_plan_credits' => (int) $wallet->held_plan_credits + $fromPlan,
                'usable_credits' => $purchasedAvailable - $fromPurchased,
                'held_credits' => (int) $wallet->held_credits + $fromPurchased,
            ]);

            $reservation = CreditReservation::create([
                'wallet_id' => $wallet->id,
                'ai_job_id' => $aiJobId,
                'held_amount' => $amount,
                'held_plan_amount' => $fromPlan,
                'held_purchased_amount' => $fromPurchased,
                'status' => 'holding',
                'expires_at' => now()->addMinutes(self::RESERVATION_TTL_MINUTES),
            ]);

            $this->recordTransaction($wallet, [
                'reservation_id' => $reservation->id,
                'type' => 'RESERVE',
                'task_type' => $taskType,
                'provider_cost_vnd' => 0,
                'plan_credits_change' => -$fromPlan,
                'held_plan_credits_change' => $fromPlan,
                'usable_credits_change' => -$fromPurchased,
                'held_credits_change' => $fromPurchased,
                'unique_key' => $resolvedKey,
            ]);

            return $reservation->fresh();
        });
    }

    /**
     * Đặt cọc Điểm tạo video cho AiJob: giữ tương thích với các caller cũ.
     */
    public function reserveVideoCredits(
        User $user,
        string $aiJobId,
        int $amount,
        ?string $uniqueKey = null
    ): CreditReservation {
        return $this->reserveCredits($user, $aiJobId, $amount, AiModel::TASK_VIDEO, $uniqueKey);
    }

    /**
     * Chốt trừ Điểm dùng chung sau khi 1 đơn vị AI (ảnh / TTS / clip / export) hoàn tất thành công.
     */
    public function commitCredits(
        CreditReservation $reservation,
        int $amount = self::VIDEO_CREDITS_PER_SHOT,
        string $taskType = AiModel::TASK_VIDEO,
        float $providerCostVnd = 0.0,
        ?string $uniqueKey = null
    ): CreditReservation {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Số điểm chốt phải lớn hơn 0.');
        }

        $walletOwnerId = (int) $reservation->wallet()->value('user_id');
        $resolvedKey = $uniqueKey ?: "commit_res_{$reservation->id}_".Str::uuid();

        return $this->withUserWalletLock($walletOwnerId, function () use ($reservation, $amount, $taskType, $providerCostVnd, $resolvedKey): CreditReservation {
            /** @var CreditReservation $lockedReservation */
            $lockedReservation = CreditReservation::where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            /** @var CreditWallet $wallet */
            $wallet = CreditWallet::where('id', $lockedReservation->wallet_id)->lockForUpdate()->firstOrFail();

            if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                return $lockedReservation;
            }

            if ($lockedReservation->status !== 'holding') {
                throw new \RuntimeException('Phiếu tạm giữ Điểm không còn ở trạng thái holding nên không thể chốt giao dịch.');
            }

            $heldPlan = (int) $lockedReservation->held_plan_amount;
            $heldPurchased = (int) $lockedReservation->held_purchased_amount;
            if (($heldPlan + $heldPurchased) < $amount) {
                throw new \RuntimeException('Số điểm đang giữ không đủ để chốt giao dịch.');
            }

            $commitPlan = min($amount, $heldPlan);
            $commitPurchased = $amount - $commitPlan;

            $wallet->update([
                'held_plan_credits' => max(0, (int) $wallet->held_plan_credits - $commitPlan),
                'held_credits' => max(0, (int) $wallet->held_credits - $commitPurchased),
            ]);

            $remainingHeldAmount = max(0, (int) $lockedReservation->held_amount - $amount);
            $remainingPlan = $heldPlan - $commitPlan;
            $remainingPurchased = $heldPurchased - $commitPurchased;

            $lockedReservation->update([
                'held_amount' => $remainingHeldAmount,
                'held_plan_amount' => $remainingPlan,
                'held_purchased_amount' => $remainingPurchased,
                'status' => $remainingHeldAmount === 0 ? 'committed' : $lockedReservation->status,
                'finished_at' => $remainingHeldAmount === 0 ? now() : $lockedReservation->finished_at,
            ]);

            $this->recordTransaction($wallet, [
                'reservation_id' => $lockedReservation->id,
                'type' => 'COMMIT',
                'task_type' => $taskType,
                'provider_cost_vnd' => round(max(0.0, $providerCostVnd), 2),
                'plan_credits_change' => 0,
                'held_plan_credits_change' => -$commitPlan,
                'usable_credits_change' => 0,
                'held_credits_change' => -$commitPurchased,
                'unique_key' => $resolvedKey,
            ]);

            return $lockedReservation->fresh();
        });
    }

    /**
     * Chốt trừ Điểm sau khi 1 shot video hoàn tất thành công (Tình huống 4).
     */
    public function commitVideoShot(
        CreditReservation $reservation,
        int $shotAmount = self::VIDEO_CREDITS_PER_SHOT,
        ?string $uniqueKey = null,
        float $providerCostVnd = 0.0
    ): CreditReservation {
        return $this->commitCredits($reservation, $shotAmount, AiModel::TASK_VIDEO, $providerCostVnd, $uniqueKey);
    }

    /**
     * Hoàn trả phần Điểm đặt cọc còn dư về đúng ngăn plan_credits / usable_credits khi tác vụ lỗi hoặc dừng giữa chừng.
     */
    public function releaseCredits(
        CreditReservation $reservation,
        string $taskType = AiModel::TASK_VIDEO,
        ?string $uniqueKey = null
    ): CreditReservation {
        $walletOwnerId = (int) $reservation->wallet()->value('user_id');
        $resolvedKey = $uniqueKey ?: "release_res_{$reservation->id}";

        return $this->withUserWalletLock($walletOwnerId, function () use ($reservation, $taskType, $resolvedKey): CreditReservation {
            /** @var CreditReservation $lockedReservation */
            $lockedReservation = CreditReservation::where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            /** @var CreditWallet $wallet */
            $wallet = CreditWallet::where('id', $lockedReservation->wallet_id)->lockForUpdate()->firstOrFail();

            if (CreditTransaction::where('unique_key', $resolvedKey)->exists()) {
                return $lockedReservation;
            }

            $refundPlan = (int) $lockedReservation->held_plan_amount;
            $refundPurchased = (int) $lockedReservation->held_purchased_amount;

            if ($refundPlan === 0 && $refundPurchased === 0) {
                $lockedReservation->update([
                    'status' => $lockedReservation->status === 'holding' ? 'committed' : $lockedReservation->status,
                    'finished_at' => $lockedReservation->finished_at ?? now(),
                ]);

                return $lockedReservation->fresh();
            }

            $canRestorePlanCredits = $refundPlan > 0 && ! $this->hasPlanCycleExpiredSinceReservation($wallet, $lockedReservation);
            $restoredPlan = $canRestorePlanCredits ? $refundPlan : 0;

            $wallet->update([
                'plan_credits' => (int) $wallet->plan_credits + $restoredPlan,
                'held_plan_credits' => max(0, (int) $wallet->held_plan_credits - $refundPlan),
                'usable_credits' => (int) $wallet->usable_credits + $refundPurchased,
                'held_credits' => max(0, (int) $wallet->held_credits - $refundPurchased),
            ]);

            $lockedReservation->update([
                'held_amount' => 0,
                'held_plan_amount' => 0,
                'held_purchased_amount' => 0,
                'status' => 'released',
                'finished_at' => now(),
            ]);

            $this->recordTransaction($wallet, [
                'reservation_id' => $lockedReservation->id,
                'type' => 'RELEASE',
                'task_type' => $taskType,
                'provider_cost_vnd' => 0,
                'plan_credits_change' => $restoredPlan,
                'held_plan_credits_change' => -$refundPlan,
                'usable_credits_change' => $refundPurchased,
                'held_credits_change' => -$refundPurchased,
                'unique_key' => $resolvedKey,
            ]);

            return $lockedReservation->fresh();
        });
    }

    public function releaseVideoReservation(
        CreditReservation $reservation,
        ?string $uniqueKey = null
    ): CreditReservation {
        return $this->releaseCredits($reservation, AiModel::TASK_VIDEO, $uniqueKey);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withUserWalletLock(int $userId, callable $callback): mixed
    {
        return Cache::lock("credit_wallet:user:{$userId}", 10)->block(5, function () use ($callback) {
            return DB::transaction($callback);
        });
    }

    private function hasPlanCycleExpiredSinceReservation(CreditWallet $wallet, CreditReservation $reservation): bool
    {
        if ($reservation->created_at !== null) {
            $expiredAfterHold = CreditTransaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('type', 'PLAN_EXPIRED')
                ->where('created_at', '>=', $reservation->created_at)
                ->exists();

            if ($expiredAfterHold) {
                return true;
            }
        }

        $quota = UserQuota::with('currentPlan')
            ->where('user_id', $wallet->user_id)
            ->first();

        if (! $quota || $quota->cycle_end_date === null) {
            return false;
        }

        if ($quota->cycle_end_date->isFuture() || $quota->cycle_end_date->isToday()) {
            return false;
        }

        $hasActivePaid = UserSubscription::query()
            ->where('user_id', $wallet->user_id)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->where('end_date', '>', now())
            ->exists();

        return ! $hasActivePaid && strtolower((string) ($quota->currentPlan?->code ?? 'free')) !== 'free';
    }

    private function lockOrCreateWalletForUser(int $userId): CreditWallet
    {
        $wallet = CreditWallet::where('user_id', $userId)->lockForUpdate()->first();
        if ($wallet !== null) {
            return $wallet;
        }

        CreditWallet::firstOrCreate(
            ['user_id' => $userId],
            [
                'plan_credits' => 0,
                'held_plan_credits' => 0,
                'usable_credits' => 0,
                'held_credits' => 0,
            ]
        );

        return CreditWallet::where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{
     *   credit_purchase_id?: int|null,
     *   reservation_id?: string|null,
     *   type: string,
     *   task_type?: string|null,
     *   provider_cost_vnd?: float|int,
     *   plan_credits_change: int,
     *   held_plan_credits_change: int,
     *   usable_credits_change: int,
     *   held_credits_change: int,
     *   unique_key: string
     * }  $data
     */
    private function recordTransaction(CreditWallet $wallet, array $data): CreditTransaction
    {
        $freshWallet = $wallet->fresh();

        return CreditTransaction::create([
            'wallet_id' => $freshWallet->id,
            'credit_purchase_id' => $data['credit_purchase_id'] ?? null,
            'reservation_id' => $data['reservation_id'] ?? null,
            'type' => $data['type'],
            'task_type' => $data['task_type'] ?? null,
            'provider_cost_vnd' => round((float) ($data['provider_cost_vnd'] ?? 0), 2),
            'plan_credits_change' => $data['plan_credits_change'],
            'held_plan_credits_change' => $data['held_plan_credits_change'],
            'plan_credits_after' => (int) $freshWallet->plan_credits,
            'held_plan_credits_after' => (int) $freshWallet->held_plan_credits,
            'usable_credits_change' => $data['usable_credits_change'],
            'held_credits_change' => $data['held_credits_change'],
            'usable_credits_after' => (int) $freshWallet->usable_credits,
            'held_credits_after' => (int) $freshWallet->held_credits,
            'unique_key' => $data['unique_key'],
        ]);
    }
}

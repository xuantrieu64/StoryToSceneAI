<?php

namespace App\Console\Commands;

use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Ai\AiQuotaService;
use Illuminate\Console\Command;

class SyncExpiredSubscriptionsCommand extends Command
{
    protected $signature = 'subscriptions:sync-expired';

    protected $description = 'Hạ cấp các tài khoản có gói trả phí đã hết hạn về gói Free và thu hồi plan_credits hết hạn';

    public function handle(AiQuotaService $quotaService): int
    {
        $today = now()->toDateString();
        $processedCount = 0;
        $downgradedCount = 0;

        UserQuota::query()
            ->with(['user', 'currentPlan'])
            ->whereHas('currentPlan', static fn ($query) => $query->where('price_vnd', '>', 0))
            ->where(static function ($query) use ($today): void {
                $query->whereNull('cycle_end_date')
                    ->orWhere('cycle_end_date', '<', $today)
                    ->orWhere(static function ($subQuery): void {
                        $subQuery
                            ->whereHas('user.userSubscriptions', static fn ($s) => $s->where('payment_status', UserSubscription::STATUS_PAID))
                            ->whereDoesntHave('user.userSubscriptions', static fn ($s) => $s
                                ->where('payment_status', UserSubscription::STATUS_PAID)
                                ->whereNotNull('end_date')
                                ->where('end_date', '>', now()));
                    });
            })
            ->chunkById(100, static function ($quotas) use ($quotaService, &$processedCount, &$downgradedCount): void {
                foreach ($quotas as $quota) {
                    $user = $quota->user;
                    if ($user === null) {
                        continue;
                    }

                    $previousCode = $quota->currentPlan?->code;
                    $resolved = $quotaService->resolveQuota($user);
                    $processedCount++;

                    if (($resolved['plan']?->code ?? 'free') !== $previousCode) {
                        $downgradedCount++;
                    }
                }
            });

        $this->info("Đã đồng bộ {$processedCount} tài khoản gói trả phí đến hạn (hạ về Free: {$downgradedCount}).");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Models\SystemSetting;

class PricingService
{
    /**
     * Chỉ tác vụ tạo video từng cú máy (Stage 8a) mới trừ Điểm sáng tạo của người dùng;
     * các tác vụ còn lại (chat, portrait, frame, tts, export) tính theo định mức gói.
     */
    public static function usesCreativeCredits(?string $taskType): bool
    {
        return strtolower(trim((string) $taskType)) === AiModel::TASK_VIDEO;
    }

    /**
     * Tính Credits/đơn vị từ giá vốn VNĐ, biên lợi nhuận và mệnh giá 1 Credit (mặc định 10đ).
     * Công thức: ceil(provider_cost_vnd / ((1 - margin_pct) * credit_face_value_vnd))
     */
    public function calculateCreditsPerUnit(
        float $providerCostVnd,
        ?float $marginPct = null,
        ?SystemSetting $settings = null
    ): int {
        if ($providerCostVnd <= 0) {
            return 0;
        }

        $resolvedSettings = $settings ?? SystemSetting::current();
        $faceValue = max(0.01, (float) ($resolvedSettings->credit_face_value_vnd ?? 10.00));
        $effectiveMargin = $marginPct !== null
            ? (float) $marginPct
            : (float) ($resolvedSettings->default_margin_pct ?? 0.1000);

        $effectiveMargin = max(0.0, min(0.95, $effectiveMargin));
        $divisor = (1.0 - $effectiveMargin) * $faceValue;

        if ($divisor <= 0) {
            return 0;
        }

        return max(1, (int) ceil($providerCostVnd / $divisor));
    }

    public function syncModelCredits(AiModel $model, ?SystemSetting $settings = null): AiModel
    {
        $taskType = strtolower(trim((string) ($model->task_type ?: '')));

        // Chỉ tác vụ tạo video (Stage 8a) trừ Điểm sáng tạo user; các tác vụ khác dùng định mức theo gói
        if (! self::usesCreativeCredits($taskType)) {
            $model->credits_per_unit = 0;

            return $model;
        }

        $cost = (float) ($model->provider_cost_vnd ?? 0);
        if ($cost > 0) {
            $model->credits_per_unit = $this->calculateCreditsPerUnit(
                $cost,
                $model->margin_pct !== null ? (float) $model->margin_pct : null,
                $settings
            );
        }

        return $model;
    }

    public function recalculateAllModelsCredits(?SystemSetting $settings = null): int
    {
        $resolvedSettings = $settings ?? SystemSetting::current();
        $updated = 0;

        AiModel::query()->each(function (AiModel $model) use ($resolvedSettings, &$updated): void {
            if (! self::usesCreativeCredits($model->task_type)) {
                if ((int) $model->credits_per_unit !== 0) {
                    $model->update(['credits_per_unit' => 0]);
                    $updated++;
                }

                return;
            }

            if ((float) ($model->provider_cost_vnd ?? 0) <= 0) {
                return;
            }

            $next = $this->calculateCreditsPerUnit(
                (float) $model->provider_cost_vnd,
                $model->margin_pct !== null ? (float) $model->margin_pct : null,
                $resolvedSettings
            );

            if ((int) $model->credits_per_unit !== $next) {
                $model->update(['credits_per_unit' => $next]);
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Ước tính chi phí Credit & giá vốn thực tế theo số lượng thực tế trước khi làm tròn ceil 1 lần.
     *
     * @return array{credits: int, provider_cost_vnd: float}
     */
    public function estimateBreakdown(
        AiModel $model,
        float|int $quantity = 1,
        bool $lipSync = false,
        ?SystemSetting $settings = null
    ): array {
        $resolvedSettings = $settings ?? SystemSetting::current();
        $taskType = strtolower(trim((string) ($model->task_type ?: '')));
        $pricingUnit = strtolower(trim((string) ($model->pricing_unit ?: 'per_clip')));
        $providerUnitCost = max(0.0, (float) ($model->provider_cost_vnd ?? 0));

        $units = match ($pricingUnit) {
            'per_1k_chars' => max(0.0, (float) $quantity) / 1000.0,
            'per_second' => max(0.0, (float) $quantity),
            'per_5s' => max(1.0, (float) ceil(max(1.0, (float) $quantity) / 5.0)),
            'per_job' => 1.0,
            default => max(1.0, (float) $quantity),
        };

        $exactProviderCostVnd = round($providerUnitCost * $units, 2);

        if (! self::usesCreativeCredits($taskType)) {
            return [
                'credits' => 0,
                'provider_cost_vnd' => $exactProviderCostVnd,
            ];
        }

        if ($model->isFreeTest()) {
            return [
                'credits' => 0,
                'provider_cost_vnd' => $exactProviderCostVnd,
            ];
        }

        if ($providerUnitCost > 0) {
            if ($exactProviderCostVnd <= 0) {
                $credits = 0;
            } else {
                $faceValue = max(0.01, (float) ($resolvedSettings->credit_face_value_vnd ?? 10.00));
                $margin = $model->margin_pct !== null
                    ? (float) $model->margin_pct
                    : (float) ($resolvedSettings->default_margin_pct ?? 0.1000);
                $margin = max(0.0, min(0.95, $margin));
                $credits = max(1, (int) ceil($exactProviderCostVnd / ((1.0 - $margin) * $faceValue)));
            }
        } else {
            // Fallback tương thích với các model chỉ cấu hình `credits_per_unit` (không có provider_cost_vnd)
            $unitCredits = max(0, (int) $model->credits_per_unit);
            $credits = match ($pricingUnit) {
                'per_1k_chars' => $quantity > 0 ? max(1, (int) ceil($unitCredits * ($quantity / 1000.0))) : 0,
                'per_second' => $unitCredits * max(1, (int) ceil((float) $quantity)),
                'per_5s' => $unitCredits * max(1, (int) ceil(max(1.0, (float) $quantity) / 5.0)),
                'per_job' => $unitCredits,
                default => $unitCredits * max(1, (int) ceil((float) $quantity)),
            };
        }

        if ($lipSync && $credits >= 0) {
            $credits += max(0, (int) ($model->config_json['lip_sync_extra_credits'] ?? 0));
        }

        return [
            'credits' => max(0, $credits),
            'provider_cost_vnd' => $exactProviderCostVnd,
        ];
    }

    public function estimateCredits(
        AiModel $model,
        float|int $quantity = 1,
        bool $lipSync = false,
        ?SystemSetting $settings = null
    ): int {
        return $this->estimateBreakdown($model, $quantity, $lipSync, $settings)['credits'];
    }
}

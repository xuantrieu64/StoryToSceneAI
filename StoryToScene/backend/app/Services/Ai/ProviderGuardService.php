<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceUnavailableException;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProviderGuardService
{
    /**
     * Kiểm tra công tắc tổng của hệ thống (`system_settings.app_ai_enabled`).
     */
    public function ensureSystemEnabled(): SystemSetting
    {
        $settings = SystemSetting::current();

        if (! $settings->app_ai_enabled) {
            $message = trim((string) ($settings->maintenance_message ?? ''));

            throw new AiServiceUnavailableException(
                $message !== '' ? $message : SystemSetting::DEFAULT_MAINTENANCE_MESSAGE,
                'maintenance'
            );
        }

        return $settings;
    }

    /**
     * Kiểm tra trạng thái & ngân sách của 1 nhà cung cấp AI.
     */
    public function ensureProviderReady(AiProvider $provider): void
    {
        if (! $provider->is_active || $provider->health_status === AiProvider::HEALTH_DISABLED) {
            throw new AiServiceUnavailableException(
                "Nhà cung cấp AI ({$provider->provider_name}) hiện đang tạm tắt bởi quản trị viên.",
                'provider_disabled'
            );
        }

        if ($provider->health_status === AiProvider::HEALTH_LOW_CREDIT) {
            throw new AiServiceUnavailableException(
                "Hệ thống AI ({$provider->provider_name}) đã chạm hạn mức chi tiêu cho phép. Vui lòng thử lại sau.",
                'low_credit'
            );
        }

        if (
            $provider->monthly_budget_vnd !== null
            && (float) $provider->monthly_budget_vnd > 0
            && (float) $provider->used_budget_vnd >= (float) $provider->monthly_budget_vnd
        ) {
            $provider->update([
                'health_status' => AiProvider::HEALTH_LOW_CREDIT,
                'last_error_message' => 'Đã vượt hạn mức ngân sách tháng.',
            ]);

            Log::warning("AI provider {$provider->provider_name} reached monthly budget limit.", [
                'provider_id' => $provider->id,
                'used_budget_vnd' => $provider->used_budget_vnd,
                'monthly_budget_vnd' => $provider->monthly_budget_vnd,
            ]);

            throw new AiServiceUnavailableException(
                "Nhà cung cấp AI ({$provider->provider_name}) đã hết hạn mức tháng. Vui lòng thử lại sau.",
                'low_credit'
            );
        }
    }

    /**
     * Kiểm tra công tắc tổng, model hoạt động và trạng thái provider trước khi chạy tác vụ AI.
     */
    public function ensureCanRunModel(AiModel $model): void
    {
        $this->ensureSystemEnabled();

        if (! $model->is_active) {
            throw new AiServiceUnavailableException(
                "Model '{$model->display_name}' hiện đang tạm tắt.",
                'provider_disabled'
            );
        }

        $provider = $model->provider ?? AiProvider::find($model->provider_id);
        if ($provider !== null) {
            $this->ensureProviderReady($provider);
        }
    }

    /**
     * Kiểm tra sẵn sàng theo tác vụ / tên provider (dùng cho Chat hoặc các chỗ fallback chưa chọn model tường minh).
     */
    public function ensureCanRunTask(string $taskType, ?string $preferredProviderName = null): ?AiModel
    {
        $this->ensureSystemEnabled();

        $model = $this->resolveTaskModel($taskType, null, $preferredProviderName);
        if ($model !== null) {
            $this->ensureCanRunModel($model);

            return $model;
        }

        if ($preferredProviderName !== null && Schema::hasTable('ai_providers')) {
            $provider = AiProvider::whereRaw('LOWER(provider_name) = ?', [strtolower(trim($preferredProviderName))])->first();
            if ($provider !== null) {
                $this->ensureProviderReady($provider);
            }
        }

        return null;
    }

    public function resolveTaskModel(
        string $taskType,
        ?string $preferredModelCode = null,
        ?string $preferredDriverOrProvider = null
    ): ?AiModel {
        if (! Schema::hasTable('ai_models')) {
            return null;
        }

        $normalizedTask = strtolower(trim($taskType));

        if ($preferredModelCode !== null && trim($preferredModelCode) !== '') {
            $trimmedCode = trim($preferredModelCode);
            $byTaskAndCode = AiModel::with('provider')
                ->where('task_type', $normalizedTask)
                ->where('model_code', $trimmedCode)
                ->where('is_active', true)
                ->first();
            if ($byTaskAndCode !== null) {
                return $byTaskAndCode;
            }

            $byCode = AiModel::with('provider')
                ->where('model_code', $trimmedCode)
                ->where('is_active', true)
                ->first();
            if ($byCode !== null) {
                return $byCode;
            }
        }

        $baseQuery = AiModel::with('provider')
            ->where('is_active', true)
            ->whereHas('provider', fn ($q) => $q->where('is_active', true));

        // 1. Model được đánh dấu mặc định đúng `task_type`
        $exactDefault = (clone $baseQuery)
            ->where('task_type', $normalizedTask)
            ->where('is_default_for_task', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
        if ($exactDefault !== null) {
            return $exactDefault;
        }

        // 2. Model khớp `task_type` + driver/provider ưu tiên
        if ($preferredDriverOrProvider !== null && trim($preferredDriverOrProvider) !== '') {
            $driver = strtolower(trim($preferredDriverOrProvider));
            $matchedDriver = (clone $baseQuery)
                ->where(function ($q) use ($normalizedTask) {
                    $q->where('task_type', $normalizedTask);
                    if (in_array($normalizedTask, [AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME], true)) {
                        $q->orWhere('model_type', 'image');
                    } elseif ($normalizedTask === AiModel::TASK_EXPORT) {
                        $q->orWhere('model_type', 'assemble');
                    } else {
                        $q->orWhere('model_type', $normalizedTask);
                    }
                })
                ->where(function ($q) use ($driver) {
                    $q->where('driver_key', $driver)
                        ->orWhereHas('provider', fn ($pq) => $pq->whereRaw('LOWER(provider_name) = ?', [$driver]));
                })
                ->orderByDesc('is_default_for_task')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
            if ($matchedDriver !== null) {
                return $matchedDriver;
            }
        }

        // 3. Bất kỳ model active nào khớp `task_type` hoặc `model_type`
        return (clone $baseQuery)
            ->where(function ($q) use ($normalizedTask) {
                $q->where('task_type', $normalizedTask);
                if (in_array($normalizedTask, [AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME], true)) {
                    $q->orWhere('model_type', 'image');
                } elseif ($normalizedTask === AiModel::TASK_EXPORT) {
                    $q->orWhere('model_type', 'assemble');
                } else {
                    $q->orWhere('model_type', $normalizedTask);
                }
            })
            ->orderByDesc('is_default_for_task')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    /**
     * Ghi nhận 1 lần gọi AI thành công vào `ai_usage_logs` và cộng dồn `used_budget_vnd`.
     *
     * @param  array{
     *   user_id?: int|null,
     *   project_id?: int|null,
     *   provider_id?: int|null,
     *   provider_name?: string|null,
     *   model_id?: int|null,
     *   ai_job_id?: string|null,
     *   task_type: string,
     *   credits_charged?: int,
     *   provider_cost_vnd?: float|int
     * }  $data
     */
    public function recordUsageSuccess(array $data): AiUsageLog
    {
        $providerId = $this->resolveProviderId($data['provider_id'] ?? null, $data['provider_name'] ?? null);
        $providerCostVnd = max(0.0, round((float) ($data['provider_cost_vnd'] ?? 0), 2));

        $log = AiUsageLog::create([
            'user_id' => $data['user_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'provider_id' => $providerId,
            'model_id' => $data['model_id'] ?? null,
            'ai_job_id' => $data['ai_job_id'] ?? null,
            'task_type' => $data['task_type'],
            'credits_charged' => max(0, (int) ($data['credits_charged'] ?? 0)),
            'provider_cost_vnd' => $providerCostVnd,
            'status' => 'success',
            'error_message' => null,
            'created_at' => now(),
        ]);

        if ($providerId !== null) {
            DB::transaction(function () use ($providerId, $providerCostVnd): void {
                /** @var AiProvider|null $provider */
                $provider = AiProvider::where('id', $providerId)->lockForUpdate()->first();
                if ($provider === null) {
                    return;
                }

                $nextUsed = round((float) $provider->used_budget_vnd + $providerCostVnd, 2);
                $updates = ['used_budget_vnd' => $nextUsed];

                if ($provider->health_status === AiProvider::HEALTH_ERROR) {
                    $updates['health_status'] = AiProvider::HEALTH_OK;
                    $updates['last_error_message'] = null;
                }

                if ($provider->monthly_budget_vnd !== null && (float) $provider->monthly_budget_vnd > 0) {
                    $budget = (float) $provider->monthly_budget_vnd;
                    $threshold = (float) ($provider->alert_threshold_pct ?? 0.8);

                    if ($nextUsed >= $budget) {
                        $updates['health_status'] = AiProvider::HEALTH_LOW_CREDIT;
                        $updates['last_error_message'] = 'Đã chạm ngưỡng ngân sách tháng.';
                    } elseif ($threshold > 0 && $nextUsed >= ($budget * $threshold)) {
                        Log::warning("AI provider {$provider->provider_name} crossed alert threshold.", [
                            'used_budget_vnd' => $nextUsed,
                            'monthly_budget_vnd' => $budget,
                        ]);
                    }
                }

                $provider->update($updates);
            });
        }

        return $log;
    }

    /**
     * Ghi nhận lỗi khi gọi nhà cung cấp AI và cập nhật `health_status` nếu cần thiết.
     *
     * @param  array{
     *   user_id?: int|null,
     *   project_id?: int|null,
     *   provider_id?: int|null,
     *   provider_name?: string|null,
     *   model_id?: int|null,
     *   ai_job_id?: string|null,
     *   task_type: string,
     *   error_message: string
     * }  $data
     */
    public function recordUsageFailure(array $data): AiUsageLog
    {
        $providerId = $this->resolveProviderId($data['provider_id'] ?? null, $data['provider_name'] ?? null);
        $errorMessage = mb_substr(trim((string) ($data['error_message'] ?? 'Unknown error')), 0, 500);

        $log = AiUsageLog::create([
            'user_id' => $data['user_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'provider_id' => $providerId,
            'model_id' => $data['model_id'] ?? null,
            'ai_job_id' => $data['ai_job_id'] ?? null,
            'task_type' => $data['task_type'],
            'credits_charged' => 0,
            'provider_cost_vnd' => 0,
            'status' => 'failed',
            'error_message' => $errorMessage,
            'created_at' => now(),
        ]);

        if ($providerId !== null) {
            $lower = mb_strtolower($errorMessage, 'UTF-8');
            $isCreditError = str_contains($lower, '402')
                || str_contains($lower, 'insufficient')
                || str_contains($lower, 'credit')
                || str_contains($lower, 'billing')
                || str_contains($lower, 'quota exceeded');

            $isCriticalError = $isCreditError
                || str_contains($lower, '(401)')
                || str_contains($lower, '(403)')
                || str_contains($lower, '(429)')
                || str_contains($lower, '(500)')
                || str_contains($lower, '(502)')
                || str_contains($lower, '(503)')
                || str_contains($lower, 'unauthorized')
                || str_contains($lower, 'invalid token');

            /** @var AiProvider|null $provider */
            $provider = AiProvider::find($providerId);
            if ($provider !== null) {
                $updates = ['last_error_message' => $errorMessage];
                if ($isCreditError) {
                    $updates['health_status'] = AiProvider::HEALTH_LOW_CREDIT;
                } elseif ($isCriticalError && $provider->health_status === AiProvider::HEALTH_OK) {
                    $updates['health_status'] = AiProvider::HEALTH_ERROR;
                }
                $provider->update($updates);
            }
        }

        return $log;
    }

    private function resolveProviderId(?int $providerId, ?string $providerName): ?int
    {
        if ($providerId !== null && $providerId > 0) {
            return $providerId;
        }

        if ($providerName !== null && trim($providerName) !== '' && Schema::hasTable('ai_providers')) {
            return AiProvider::firstOrCreate(
                ['provider_name' => strtolower(trim($providerName))],
                ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
            )->id;
        }

        return null;
    }
}

<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\CreditPackage;
use App\Models\CreditPurchase;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\FinalVideoRender;
use App\Models\ShotVideoVariant;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Ai\AiModelCatalog;
use App\Services\Ai\PricingService;
use App\Services\Billing\CreditWalletService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminAiManagementService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly CreditWalletService $creditWalletService,
    ) {}

    public function getSystemSettings(): SystemSetting
    {
        return SystemSetting::current();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSystemSettings(array $data, User $actor, ?string $ip = null): array
    {
        return DB::transaction(function () use ($data, $actor, $ip): array {
            $settings = SystemSetting::query()->orderBy('id')->lockForUpdate()->first();
            if ($settings === null) {
                $settings = SystemSetting::create([
                    'app_ai_enabled' => true,
                    'credit_face_value_vnd' => 10.00,
                    'default_margin_pct' => 0.1000,
                ]);
            }

            $updates = [];
            if (array_key_exists('app_ai_enabled', $data)) {
                $updates['app_ai_enabled'] = (bool) $data['app_ai_enabled'];
            }
            if (array_key_exists('maintenance_message', $data)) {
                $msg = trim((string) ($data['maintenance_message'] ?? ''));
                $updates['maintenance_message'] = $msg !== '' ? mb_substr($msg, 0, 255) : null;
            }
            if (array_key_exists('credit_face_value_vnd', $data)) {
                $updates['credit_face_value_vnd'] = round(max(0.1, (float) $data['credit_face_value_vnd']), 2);
            }
            if (array_key_exists('default_margin_pct', $data)) {
                $updates['default_margin_pct'] = round(max(0.0, min(0.95, (float) $data['default_margin_pct'])), 4);
            }

            if ($updates !== []) {
                $settings->update($updates);
            }

            $recalculatedCount = 0;
            if (! empty($data['recalculate_models'])) {
                $recalculatedCount = $this->pricingService->recalculateAllModelsCredits($settings->fresh());
            }

            ActivityLog::create([
                'user_id' => $actor->id,
                'action' => 'admin.ai.settings_updated',
                'entity_name' => 'system_settings',
                'entity_id' => (string) $settings->id,
                'ip_address' => $ip,
                'meta_json' => array_merge($updates, ['recalculated_models' => $recalculatedCount]),
            ]);

            return [
                'settings' => $settings->fresh(),
                'recalculated_models' => $recalculatedCount,
            ];
        });
    }

    /**
     * @return Collection<int, AiProvider>
     */
    public function listProviders(): Collection
    {
        return AiProvider::query()
            ->withCount('models')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProvider(AiProvider $provider, array $data, User $actor, ?string $ip = null): AiProvider
    {
        return DB::transaction(function () use ($provider, $data, $actor, $ip): AiProvider {
            $updates = [];

            if (array_key_exists('is_active', $data)) {
                $isActive = (bool) $data['is_active'];
                $updates['is_active'] = $isActive;
                if (! $isActive && ! array_key_exists('health_status', $data)) {
                    $updates['health_status'] = AiProvider::HEALTH_DISABLED;
                } elseif ($isActive && $provider->health_status === AiProvider::HEALTH_DISABLED && ! array_key_exists('health_status', $data)) {
                    $updates['health_status'] = AiProvider::HEALTH_OK;
                    $updates['last_error_message'] = null;
                }
            }

            if (array_key_exists('monthly_budget_vnd', $data)) {
                $val = $data['monthly_budget_vnd'];
                $updates['monthly_budget_vnd'] = ($val === null || $val === '') ? null : round(max(0.0, (float) $val), 2);
            }

            if (array_key_exists('alert_threshold_pct', $data)) {
                $updates['alert_threshold_pct'] = round(max(0.1, min(1.0, (float) $data['alert_threshold_pct'])), 4);
            }

            if (array_key_exists('health_status', $data) && is_string($data['health_status'])) {
                $updates['health_status'] = $data['health_status'];
                if ($data['health_status'] === AiProvider::HEALTH_OK && ! array_key_exists('last_error_message', $data)) {
                    $updates['last_error_message'] = null;
                }
            }

            if (array_key_exists('last_error_message', $data)) {
                $msg = trim((string) ($data['last_error_message'] ?? ''));
                $updates['last_error_message'] = $msg !== '' ? mb_substr($msg, 0, 500) : null;
            }

            if ($updates !== []) {
                $provider->update($updates);
            }

            ActivityLog::create([
                'user_id' => $actor->id,
                'action' => 'admin.ai.provider_updated',
                'entity_name' => 'ai_providers',
                'entity_id' => (string) $provider->id,
                'ip_address' => $ip,
                'meta_json' => array_merge(['provider_name' => $provider->provider_name], $updates),
            ]);

            return $provider->fresh()->loadCount('models');
        });
    }

    public function toggleProvider(AiProvider $provider, ?bool $targetState, User $actor, ?string $ip = null): AiProvider
    {
        $nextState = $targetState ?? ! $provider->is_active;

        return $this->updateProvider($provider, [
            'is_active' => $nextState,
            'health_status' => $nextState ? AiProvider::HEALTH_OK : AiProvider::HEALTH_DISABLED,
        ], $actor, $ip);
    }

    public function resetProviderBudget(AiProvider $provider, User $actor, ?string $ip = null): AiProvider
    {
        return DB::transaction(function () use ($provider, $actor, $ip): AiProvider {
            $updates = [
                'used_budget_vnd' => 0,
                'budget_reset_at' => now(),
            ];

            if ($provider->health_status === AiProvider::HEALTH_LOW_CREDIT) {
                $updates['health_status'] = $provider->is_active ? AiProvider::HEALTH_OK : AiProvider::HEALTH_DISABLED;
                $updates['last_error_message'] = null;
            }

            $provider->update($updates);

            ActivityLog::create([
                'user_id' => $actor->id,
                'action' => 'admin.ai.provider_budget_reset',
                'entity_name' => 'ai_providers',
                'entity_id' => (string) $provider->id,
                'ip_address' => $ip,
                'meta_json' => ['provider_name' => $provider->provider_name],
            ]);

            return $provider->fresh()->loadCount('models');
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, AiModel>
     */
    public function listModels(array $filters = []): Collection
    {
        $query = AiModel::query()->with('provider')->orderBy('task_type')->orderBy('sort_order')->orderBy('id');

        if (! empty($filters['task_type'])) {
            $query->where('task_type', $filters['task_type']);
        }
        if (! empty($filters['provider_id'])) {
            $query->where('provider_id', (int) $filters['provider_id']);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createModel(array $data, User $actor, ?string $ip = null): AiModel
    {
        return DB::transaction(function () use ($data, $actor, $ip): AiModel {
            $driverKey = strtolower(trim((string) $data['driver_key']));
            $providerId = ! empty($data['provider_id'])
                ? (int) $data['provider_id']
                : AiProvider::firstOrCreate(
                    ['provider_name' => $driverKey],
                    ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
                )->id;

            $taskType = strtolower(trim((string) $data['task_type']));
            $requestedCode = trim((string) ($data['model_code'] ?? ''));
            if ($requestedCode === '' || AiModelCatalog::belongsToDifferentDriver($driverKey, $requestedCode)) {
                $preset = AiModelCatalog::resolvePreset($taskType, $driverKey);
                $modelCode = $preset !== null ? (string) $preset['model_code'] : $requestedCode;
            } else {
                $modelCode = $requestedCode;
            }

            if ($modelCode === '') {
                throw ValidationException::withMessages([
                    'model_code' => ['Không xác định được model AI cho nhà cung cấp đã chọn.'],
                ]);
            }

            $preset = AiModelCatalog::resolvePreset($taskType, $driverKey, $modelCode);

            $exists = AiModel::where('provider_id', $providerId)
                ->where('task_type', $taskType)
                ->where('model_code', $modelCode)
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'model_code' => ['Model này đã tồn tại trong tác vụ và nhà cung cấp đã chọn. Bạn có thể bấm biểu tượng Ngôi sao ở bảng để đặt làm mặc định ngay.'],
                ]);
            }

            $isDefault = (bool) ($data['is_default_for_task'] ?? false);
            if ($isDefault) {
                AiModel::where('task_type', $taskType)->update(['is_default_for_task' => false]);
            }

            $providerCost = round(max(0.0, (float) ($data['provider_cost_vnd'] ?? 0)), 2);
            $marginPct = array_key_exists('margin_pct', $data) && $data['margin_pct'] !== null && $data['margin_pct'] !== ''
                ? round(max(0.0, min(0.95, (float) $data['margin_pct'])), 4)
                : null;
            $resolvedDisplayName = trim((string) ($data['display_name'] ?? ''));
            if ($resolvedDisplayName === '' && $preset !== null) {
                $resolvedDisplayName = (string) $preset['display_name'];
            }
            $resolvedConfig = is_array($data['config_json'] ?? null)
                ? $data['config_json']
                : ($preset['config_json'] ?? null);

            $model = new AiModel([
                'provider_id' => $providerId,
                'model_code' => $modelCode,
                'display_name' => $resolvedDisplayName !== '' ? $resolvedDisplayName : $modelCode,
                'model_type' => $this->resolveModelTypeFromTask($taskType),
                'task_type' => $taskType,
                'driver_key' => $driverKey,
                'is_default_for_task' => $isDefault,
                'tier' => $data['tier'] ?? ($preset['tier'] ?? ($taskType === AiModel::TASK_TTS ? null : 'standard')),
                'credits_per_unit' => 0,
                'provider_cost_vnd' => $providerCost,
                'margin_pct' => $marginPct,
                'pricing_unit' => $data['pricing_unit'] ?? ($preset['pricing_unit'] ?? $this->defaultPricingUnitForTask($taskType)),
                'config_json' => $resolvedConfig,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'sort_order' => (int) ($data['sort_order'] ?? 10),
            ]);

            $this->pricingService->syncModelCredits($model);
            if ($taskType === AiModel::TASK_VIDEO) {
                if ($providerCost <= 0 && isset($data['credits_per_unit'])) {
                    $model->credits_per_unit = max(0, (int) $data['credits_per_unit']);
                }
                if ($model->credits_per_unit > 0 || $providerCost > 0) {
                    $cfg = is_array($model->config_json) ? $model->config_json : [];
                    $cfg['is_free_test'] = false;
                    $model->config_json = $cfg;
                }
            } else {
                $model->credits_per_unit = 0;
            }
            $model->save();

            ActivityLog::create([
                'user_id' => $actor->id,
                'action' => 'admin.ai.model_created',
                'entity_name' => 'ai_models',
                'entity_id' => (string) $model->id,
                'ip_address' => $ip,
                'meta_json' => [
                    'task_type' => $model->task_type,
                    'driver_key' => $model->driver_key,
                    'model_code' => $model->model_code,
                    'provider_cost_vnd' => (float) $model->provider_cost_vnd,
                    'credits_per_unit' => (int) $model->credits_per_unit,
                ],
            ]);

            return $model->fresh('provider');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateModel(AiModel $model, array $data, User $actor, ?string $ip = null): AiModel
    {
        return DB::transaction(function () use ($model, $data, $actor, $ip): AiModel {
            $taskType = array_key_exists('task_type', $data)
                ? strtolower(trim((string) $data['task_type']))
                : ($model->task_type ?: AiModel::TASK_VIDEO);

            $driverKey = array_key_exists('driver_key', $data)
                ? strtolower(trim((string) $data['driver_key']))
                : ($model->driver_key ?: ($model->provider?->provider_name ?? 'gemini'));

            if (! empty($data['provider_id'])) {
                $providerId = (int) $data['provider_id'];
            } elseif (array_key_exists('driver_key', $data) && $driverKey !== '') {
                $currentProviderName = strtolower(trim((string) ($model->provider?->provider_name ?? '')));
                $providerId = ($currentProviderName === $driverKey && $model->provider_id)
                    ? $model->provider_id
                    : AiProvider::firstOrCreate(
                        ['provider_name' => $driverKey],
                        ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
                    )->id;
            } else {
                $providerId = $model->provider_id;
            }

            $requestedCode = array_key_exists('model_code', $data)
                ? trim((string) ($data['model_code'] ?? ''))
                : $model->model_code;
            if ($requestedCode === '' || AiModelCatalog::belongsToDifferentDriver($driverKey, $requestedCode)) {
                $fallbackPreset = AiModelCatalog::resolvePreset($taskType, $driverKey);
                $modelCode = $fallbackPreset !== null ? (string) $fallbackPreset['model_code'] : $requestedCode;
            } else {
                $modelCode = $requestedCode;
            }

            $duplicate = AiModel::where('provider_id', $providerId)
                ->where('task_type', $taskType)
                ->where('model_code', $modelCode)
                ->where('id', '!=', $model->id)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'model_code' => ['Model này đã tồn tại trong tác vụ và nhà cung cấp đã chọn. Bạn có thể bấm biểu tượng Ngôi sao ở bảng để đặt làm mặc định ngay.'],
                ]);
            }

            $preset = AiModelCatalog::resolvePreset($taskType, $driverKey, $modelCode);

            $isDefault = array_key_exists('is_default_for_task', $data)
                ? (bool) $data['is_default_for_task']
                : (bool) $model->is_default_for_task;
            if ($isDefault) {
                AiModel::where('task_type', $taskType)
                    ->where('id', '!=', $model->id)
                    ->update(['is_default_for_task' => false]);
            }

            $providerCost = array_key_exists('provider_cost_vnd', $data)
                ? round(max(0.0, (float) $data['provider_cost_vnd']), 2)
                : (float) $model->provider_cost_vnd;

            $marginPct = array_key_exists('margin_pct', $data)
                ? (($data['margin_pct'] === null || $data['margin_pct'] === '') ? null : round(max(0.0, min(0.95, (float) $data['margin_pct'])), 4))
                : ($model->margin_pct !== null ? (float) $model->margin_pct : null);

            $configJson = array_key_exists('config_json', $data)
                ? (is_array($data['config_json']) ? $data['config_json'] : null)
                : ($preset !== null && $modelCode !== $model->model_code ? ($preset['config_json'] ?? null) : $model->config_json);

            $model->fill([
                'provider_id' => $providerId,
                'model_code' => $modelCode,
                'display_name' => array_key_exists('display_name', $data) ? trim((string) $data['display_name']) : $model->display_name,
                'model_type' => $this->resolveModelTypeFromTask($taskType),
                'task_type' => $taskType,
                'driver_key' => $driverKey,
                'is_default_for_task' => $isDefault,
                'tier' => array_key_exists('tier', $data) ? $data['tier'] : $model->tier,
                'provider_cost_vnd' => $providerCost,
                'margin_pct' => $marginPct,
                'pricing_unit' => $data['pricing_unit'] ?? $model->pricing_unit,
                'config_json' => $configJson,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $model->is_active,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $model->sort_order,
            ]);

            if ($taskType !== AiModel::TASK_VIDEO) {
                $model->credits_per_unit = 0;
            } elseif ($providerCost > 0) {
                $this->pricingService->syncModelCredits($model);
            } elseif (array_key_exists('credits_per_unit', $data) && $data['credits_per_unit'] !== null) {
                $model->credits_per_unit = max(0, (int) $data['credits_per_unit']);
            } elseif (! array_key_exists('provider_cost_vnd', $data)) {
                // Giữ nguyên credits_per_unit nếu chỉ bật/tắt hoặc đặt mặc định
            } else {
                $model->credits_per_unit = 0;
            }

            if ($taskType === AiModel::TASK_VIDEO && ((int) $model->credits_per_unit > 0 || $providerCost > 0)) {
                $cfg = is_array($model->config_json) ? $model->config_json : [];
                $cfg['is_free_test'] = false;
                $model->config_json = $cfg;
            }

            $model->save();

            ActivityLog::create([
                'user_id' => $actor->id,
                'action' => 'admin.ai.model_updated',
                'entity_name' => 'ai_models',
                'entity_id' => (string) $model->id,
                'ip_address' => $ip,
                'meta_json' => [
                    'task_type' => $model->task_type,
                    'model_code' => $model->model_code,
                    'provider_cost_vnd' => (float) $model->provider_cost_vnd,
                    'credits_per_unit' => (int) $model->credits_per_unit,
                ],
            ]);

            return $model->fresh('provider');
        });
    }

    public function setDefaultModel(AiModel $model, User $actor, ?string $ip = null): AiModel
    {
        return $this->updateModel($model, [
            'is_default_for_task' => true,
            'is_active' => true,
        ], $actor, $ip);
    }

    public function toggleModel(AiModel $model, ?bool $targetState, User $actor, ?string $ip = null): AiModel
    {
        return $this->updateModel($model, [
            'is_active' => $targetState ?? ! $model->is_active,
        ], $actor, $ip);
    }

    public function deleteModel(AiModel $model, User $actor, ?string $ip = null): void
    {
        $inUse = AiJob::where('ai_model_id', $model->id)->exists()
            || ShotVideoVariant::where('ai_model_id', $model->id)->exists()
            || FinalVideoRender::where('ai_model_id', $model->id)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'model' => ['Model này đã phát sinh lịch sử job hoặc video nên không thể xóa. Hãy tắt trạng thái kích hoạt thay vì xóa.'],
            ]);
        }

        $modelCode = $model->model_code;
        $modelId = $model->id;
        $model->delete();

        ActivityLog::create([
            'user_id' => $actor->id,
            'action' => 'admin.ai.model_deleted',
            'entity_name' => 'ai_models',
            'entity_id' => (string) $modelId,
            'ip_address' => $ip,
            'meta_json' => ['model_code' => $modelCode],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, recent_errors: Collection<int, AiUsageLog>, logs: LengthAwarePaginator}
     */
    public function getUsageAnalytics(array $filters = []): array
    {
        $settings = SystemSetting::current();
        $faceValue = (float) ($settings->credit_face_value_vnd ?? 10.00);

        $baseQuery = AiUsageLog::query();
        $this->applyUsageFilters($baseQuery, $filters);

        $agg = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total_requests')
            ->selectRaw("SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success_requests")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_requests")
            ->selectRaw('COALESCE(SUM(credits_charged), 0) as total_credits_charged')
            ->selectRaw('COALESCE(SUM(provider_cost_vnd), 0) as total_provider_cost_vnd')
            ->first();

        $creditsCharged = (int) ($agg->total_credits_charged ?? 0);
        $creditsValueVnd = round($creditsCharged * $faceValue, 2);
        $providerCostVnd = round((float) ($agg->total_provider_cost_vnd ?? 0), 2);

        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 20)));
        $logs = (clone $baseQuery)
            ->with(['user:id,full_name,email', 'project:id,title', 'provider:id,provider_name', 'model:id,model_code,display_name'])
            ->orderByDesc('id')
            ->paginate($perPage);

        $recentErrors = AiUsageLog::query()
            ->with(['user:id,full_name,email', 'provider:id,provider_name', 'model:id,model_code,display_name'])
            ->where('status', 'failed')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return [
            'summary' => [
                'total_requests' => (int) ($agg->total_requests ?? 0),
                'success_requests' => (int) ($agg->success_requests ?? 0),
                'failed_requests' => (int) ($agg->failed_requests ?? 0),
                'total_credits_charged' => $creditsCharged,
                'total_credits_value_vnd' => $creditsValueVnd,
                'total_provider_cost_vnd' => $providerCostVnd,
                'estimated_margin_vnd' => round($creditsValueVnd - $providerCostVnd, 2),
                'credit_face_value_vnd' => $faceValue,
            ],
            'recent_errors' => $recentErrors,
            'logs' => $logs,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listCreditTransactions(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 20)));
        $query = CreditTransaction::query()
            ->with(['wallet.user:id,full_name,email'])
            ->orderByDesc('id');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['task_type'])) {
            $query->where('task_type', $filters['task_type']);
        }
        if (! empty($filters['user_id'])) {
            $userId = (int) $filters['user_id'];
            $query->whereHas('wallet', fn ($wq) => $wq->where('user_id', $userId));
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(function ($sub) use ($like) {
                $sub->where('unique_key', 'like', $like)
                    ->orWhereHas('wallet.user', fn ($uq) => $uq->where('full_name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * @return array{packages: Collection<int, CreditPackage>, purchases: LengthAwarePaginator}
     */
    public function listCreditPackagesAndPurchases(array $filters = []): array
    {
        $packages = CreditPackage::query()->orderBy('price_vnd')->orderBy('id')->get();
        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 15)));
        $purchases = CreditPurchase::query()
            ->with(['user:id,full_name,email', 'creditPackage:id,code,name,credit_amount'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return [
            'packages' => $packages,
            'purchases' => $purchases,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertCreditPackage(?CreditPackage $package, array $data, User $actor, ?string $ip = null): CreditPackage
    {
        $payload = [
            'code' => trim((string) $data['code']),
            'name' => trim((string) $data['name']),
            'price_vnd' => round(max(1000, (float) $data['price_vnd']), 2),
            'credit_amount' => max(1, (int) $data['credit_amount']),
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];

        $saved = $package !== null
            ? tap($package)->update($payload)
            : CreditPackage::create($payload);

        ActivityLog::create([
            'user_id' => $actor->id,
            'action' => $package ? 'admin.credit_package.updated' : 'admin.credit_package.created',
            'entity_name' => 'credit_packages',
            'entity_id' => (string) $saved->id,
            'ip_address' => $ip,
            'meta_json' => ['code' => $saved->code, 'credit_amount' => $saved->credit_amount],
        ]);

        return $saved->fresh();
    }

    /**
     * @param  Builder<AiUsageLog>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyUsageFilters($query, array $filters): void
    {
        if (! empty($filters['task_type'])) {
            $query->where('task_type', $filters['task_type']);
        }
        if (! empty($filters['provider_id'])) {
            $query->where('provider_id', (int) $filters['provider_id']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(function ($sub) use ($like) {
                $sub->where('error_message', 'like', $like)
                    ->orWhereHas('user', fn ($uq) => $uq->where('full_name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }
    }

    /**
     * Đối soát 3 chặng cho Admin: Credit tạm giữ (HOLD) -> Trừ ở Nhà cung cấp -> Thực trừ / Hoàn User (COMMIT / RELEASE).
     *
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, items: array<int, array<string, mixed>>, paginator: LengthAwarePaginator}
     */
    public function listReservationsAndDeductions(array $filters = []): array
    {
        $perPage = max(10, min(50, (int) ($filters['per_page'] ?? 20)));
        $taskToJobType = [
            AiModel::TASK_VIDEO => 'generate_videos',
            AiModel::TASK_FRAME => 'generate_frames',
            AiModel::TASK_TTS => 'generate_voices',
            AiModel::TASK_PORTRAIT => 'generate_portrait',
            AiModel::TASK_EXPORT => 'export_video',
        ];

        $query = CreditReservation::query()
            ->with([
                'wallet.user:id,full_name,email',
                'job.project:id,title',
                'job.model.provider:id,provider_name,used_budget_vnd,monthly_budget_vnd,health_status',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['task_type'])) {
            $mappedJobType = $taskToJobType[$filters['task_type']] ?? $filters['task_type'];
            $query->whereHas('job', fn ($jq) => $jq->where('job_type', $mappedJobType));
        }

        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(function ($sub) use ($like) {
                $sub->where('ai_job_id', 'like', $like)
                    ->orWhereHas('wallet.user', fn ($uq) => $uq->where('full_name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('job.project', fn ($pq) => $pq->where('title', 'like', $like));
            });
        }

        $paginator = $query->paginate($perPage);
        $rows = collect($paginator->items());
        $resIds = $rows->pluck('id')->all();
        $jobIds = $rows->pluck('ai_job_id')->filter()->unique()->all();

        $txnsByRes = ! empty($resIds)
            ? CreditTransaction::query()
                ->whereIn('reservation_id', $resIds)
                ->orderBy('id')
                ->get()
                ->groupBy('reservation_id')
            : collect();

        $usageByJob = ! empty($jobIds)
            ? AiUsageLog::query()
                ->with(['provider:id,provider_name', 'model:id,model_code,display_name'])
                ->whereIn('ai_job_id', $jobIds)
                ->orderBy('id')
                ->get()
                ->groupBy('ai_job_id')
            : collect();

        $items = $rows->map(function (CreditReservation $res) use ($txnsByRes, $usageByJob): array {
            $job = $res->job;
            $wallet = $res->wallet;
            $user = $wallet?->user;
            $model = $job?->model;
            $provider = $model?->provider;
            $txns = $txnsByRes->get($res->id, collect());
            $logs = $job ? $usageByJob->get($job->id, collect()) : collect();

            $holdTxns = $txns->whereIn('type', ['RESERVE', 'HOLD']);
            $commitTxns = $txns->where('type', 'COMMIT');
            $releaseTxns = $txns->where('type', 'RELEASE');

            $heldInitialPlan = (int) $holdTxns->sum(fn (CreditTransaction $t) => abs((int) $t->plan_credits_change));
            $heldInitialPurchased = (int) $holdTxns->sum(fn (CreditTransaction $t) => abs((int) $t->usable_credits_change));
            $heldInitialTotal = $heldInitialPlan + $heldInitialPurchased;
            if ($heldInitialTotal === 0) {
                $heldInitialTotal = (int) $res->held_amount;
                $heldInitialPlan = (int) $res->held_plan_amount;
                $heldInitialPurchased = (int) $res->held_purchased_amount;
            }

            $userCommittedPlan = (int) $commitTxns->sum(fn (CreditTransaction $t) => abs((int) $t->held_plan_credits_change));
            $userCommittedPurchased = (int) $commitTxns->sum(fn (CreditTransaction $t) => abs((int) $t->held_credits_change));
            $userCommittedTotal = $userCommittedPlan + $userCommittedPurchased;

            $userRefundedPlan = (int) $releaseTxns->sum(fn (CreditTransaction $t) => max(0, (int) $t->plan_credits_change));
            $userRefundedPurchased = (int) $releaseTxns->sum(fn (CreditTransaction $t) => max(0, (int) $t->usable_credits_change));
            $userRefundedTotal = $userRefundedPlan + $userRefundedPurchased;

            $providerCostFromLogs = round((float) $logs->sum('provider_cost_vnd'), 2);
            $providerCostFromTxns = round((float) $commitTxns->sum('provider_cost_vnd'), 2);
            $providerCostVnd = $providerCostFromLogs > 0 ? $providerCostFromLogs : $providerCostFromTxns;

            $timeline = $txns->map(fn (CreditTransaction $t) => [
                'source' => 'ledger',
                'type' => $t->type,
                'task_type' => $t->task_type,
                'plan_delta' => (int) $t->plan_credits_change,
                'usable_delta' => (int) $t->usable_credits_change,
                'held_plan_delta' => (int) $t->held_plan_credits_change,
                'held_usable_delta' => (int) $t->held_credits_change,
                'provider_cost_vnd' => (float) $t->provider_cost_vnd,
                'created_at' => $t->created_at?->toIso8601String(),
            ])->merge($logs->map(fn (AiUsageLog $log) => [
                'source' => 'provider_log',
                'type' => $log->status === 'success' ? 'PROVIDER_OK' : 'PROVIDER_ERROR',
                'task_type' => $log->task_type,
                'credits_charged' => (int) $log->credits_charged,
                'provider_cost_vnd' => (float) $log->provider_cost_vnd,
                'provider_name' => $log->provider?->provider_name,
                'model_code' => $log->model?->model_code,
                'error_message' => $log->error_message,
                'created_at' => $log->created_at?->toIso8601String(),
            ]))->sortBy('created_at')->values()->all();

            return [
                'id' => (string) $res->id,
                'status' => $res->status,
                'ai_job_id' => $res->ai_job_id,
                'job_type' => $job?->job_type,
                'job_status' => $job?->status,
                'job_progress' => (int) ($job?->progress ?? 0),
                'job_error' => $job?->error_message,
                'task_type' => match ($job?->job_type) {
                    'generate_videos' => AiModel::TASK_VIDEO,
                    'generate_frames' => AiModel::TASK_FRAME,
                    'generate_voices' => AiModel::TASK_TTS,
                    'generate_portrait' => AiModel::TASK_PORTRAIT,
                    'export_video' => AiModel::TASK_EXPORT,
                    default => $txns->first()?->task_type,
                },
                'user' => $user ? [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                ] : null,
                'wallet' => $wallet ? [
                    'plan_credits' => (int) $wallet->plan_credits,
                    'usable_credits' => (int) $wallet->usable_credits,
                    'available_credits' => (int) $wallet->plan_credits + (int) $wallet->usable_credits,
                    'held_total' => (int) $wallet->held_plan_credits + (int) $wallet->held_credits,
                ] : null,
                'project' => $job?->project ? [
                    'id' => $job->project->id,
                    'title' => $job->project->title,
                ] : null,
                'model' => $model ? [
                    'model_code' => $model->model_code,
                    'display_name' => $model->display_name,
                    'credits_per_unit' => (int) $model->credits_per_unit,
                    'pricing_unit' => $model->pricing_unit,
                ] : null,
                'provider' => $provider ? [
                    'id' => $provider->id,
                    'provider_name' => $provider->provider_name,
                    'used_budget_vnd' => (float) ($provider->used_budget_vnd ?? 0),
                    'monthly_budget_vnd' => $provider->monthly_budget_vnd !== null ? (float) $provider->monthly_budget_vnd : null,
                ] : null,
                'held_initial_credits' => $heldInitialTotal,
                'held_initial_plan' => $heldInitialPlan,
                'held_initial_purchased' => $heldInitialPurchased,
                'held_remaining_credits' => $res->status === 'holding' ? (int) $res->held_amount : 0,
                'user_charged_credits' => $userCommittedTotal,
                'user_charged_plan' => $userCommittedPlan,
                'user_charged_purchased' => $userCommittedPurchased,
                'user_refunded_credits' => $userRefundedTotal,
                'provider_cost_vnd' => $providerCostVnd,
                'is_expired' => $res->status === 'holding' && $res->expires_at !== null && $res->expires_at->isPast(),
                'expires_at' => $res->expires_at?->toIso8601String(),
                'finished_at' => $res->finished_at?->toIso8601String(),
                'created_at' => $res->created_at?->toIso8601String(),
                'timeline' => $timeline,
            ];
        })->values()->all();

        $holdingCredits = (int) CreditReservation::query()->where('status', 'holding')->sum('held_amount');
        $holdingCount = (int) CreditReservation::query()->where('status', 'holding')->count();
        $expiredHoldingCount = (int) CreditReservation::query()
            ->where('status', 'holding')
            ->where('expires_at', '<', now())
            ->count();

        $committedCredits = (int) CreditTransaction::query()
            ->where('type', 'COMMIT')
            ->selectRaw('COALESCE(SUM(ABS(held_plan_credits_change) + ABS(held_credits_change)), 0) as total')
            ->value('total');

        $releasedCredits = (int) CreditTransaction::query()
            ->where('type', 'RELEASE')
            ->selectRaw('COALESCE(SUM(ABS(held_plan_credits_change) + ABS(held_credits_change)), 0) as total')
            ->value('total');

        $videoCommittedCredits = (int) CreditTransaction::query()
            ->where('type', 'COMMIT')
            ->where('task_type', AiModel::TASK_VIDEO)
            ->selectRaw('COALESCE(SUM(ABS(held_plan_credits_change) + ABS(held_credits_change)), 0) as total')
            ->value('total');

        $videoHoldingCredits = (int) CreditReservation::query()
            ->where('status', 'holding')
            ->whereHas('job', fn ($jq) => $jq->where('job_type', 'generate_videos'))
            ->sum('held_amount');

        $providers = AiProvider::query()
            ->orderBy('id')
            ->get(['id', 'provider_name', 'used_budget_vnd', 'monthly_budget_vnd', 'health_status'])
            ->map(fn (AiProvider $p) => [
                'id' => $p->id,
                'provider_name' => $p->provider_name,
                'used_budget_vnd' => round((float) ($p->used_budget_vnd ?? 0), 2),
                'monthly_budget_vnd' => $p->monthly_budget_vnd !== null ? (float) $p->monthly_budget_vnd : null,
                'health_status' => $p->health_status ?: AiProvider::HEALTH_OK,
            ])
            ->values()
            ->all();

        return [
            'summary' => [
                'holding_credits' => $holdingCredits,
                'holding_count' => $holdingCount,
                'expired_holding_count' => $expiredHoldingCount,
                'committed_credits' => $committedCredits,
                'released_credits' => $releasedCredits,
                'video_holding_credits' => $videoHoldingCredits,
                'video_committed_credits' => $videoCommittedCredits,
                'total_provider_cost_vnd' => round((float) AiUsageLog::query()->sum('provider_cost_vnd'), 2),
                'providers' => $providers,
            ],
            'items' => $items,
            'paginator' => $paginator,
        ];
    }

    public function releaseReservationManually(CreditReservation $reservation, User $actor, ?string $ip = null): CreditReservation
    {
        if ($reservation->status !== 'holding') {
            throw ValidationException::withMessages([
                'reservation' => ['Phiếu giữ cọc này không còn ở trạng thái đang tạm giữ (holding).'],
            ]);
        }

        $reservation->loadMissing('job');
        $job = $reservation->job;
        $taskType = match ($job?->job_type) {
            'generate_videos' => AiModel::TASK_VIDEO,
            'generate_frames' => AiModel::TASK_FRAME,
            'generate_voices' => AiModel::TASK_TTS,
            'generate_portrait' => AiModel::TASK_PORTRAIT,
            'export_video' => AiModel::TASK_EXPORT,
            default => AiModel::TASK_VIDEO,
        };

        $released = $this->creditWalletService->releaseCredits(
            $reservation,
            $taskType,
            sprintf('admin_release_res_%s_%d', $reservation->id, now()->timestamp)
        );

        if ($job && in_array($job->status, ['QUEUED', 'RUNNING'], true)) {
            $job->update([
                'status' => 'FAILED',
                'progress' => 100,
                'error_message' => 'Quản trị viên đã hoàn cọc thủ công.',
                'finished_at' => now(),
            ]);
        }

        ActivityLog::create([
            'user_id' => $actor->id,
            'action' => 'admin.ai.reservation_released',
            'entity_name' => 'credit_reservations',
            'entity_id' => (string) $reservation->id,
            'ip_address' => $ip,
            'meta_json' => [
                'ai_job_id' => $reservation->ai_job_id,
                'task_type' => $taskType,
            ],
        ]);

        return $released;
    }

    public function reconcileExpiredReservations(User $actor, ?string $ip = null): int
    {
        $releasedCount = $this->creditWalletService->reconcileExpiredReservations();

        ActivityLog::create([
            'user_id' => $actor->id,
            'action' => 'admin.ai.reservations_reconciled',
            'entity_name' => 'credit_reservations',
            'entity_id' => 'batch',
            'ip_address' => $ip,
            'meta_json' => ['released_count' => $releasedCount],
        ]);

        return $releasedCount;
    }

    private function resolveModelTypeFromTask(string $taskType): string
    {
        return match ($taskType) {
            AiModel::TASK_CHAT => 'chat',
            AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME => 'image',
            AiModel::TASK_TTS => 'tts',
            AiModel::TASK_EXPORT => 'assemble',
            default => 'video',
        };
    }

    private function defaultPricingUnitForTask(string $taskType): string
    {
        return match ($taskType) {
            AiModel::TASK_CHAT => 'per_turn',
            AiModel::TASK_TTS => 'per_1k_chars',
            AiModel::TASK_EXPORT => 'per_job',
            AiModel::TASK_VIDEO => 'per_5s',
            default => 'per_clip',
        };
    }
}

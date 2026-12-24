<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\CreditPackage;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Services\Admin\AdminAiManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAiManagementController extends Controller
{
    public function __construct(
        private readonly AdminAiManagementService $service,
    ) {}

    public function settings(): JsonResponse
    {
        $settings = $this->service->getSystemSettings();

        return response()->json([
            'data' => [
                'app_ai_enabled' => (bool) $settings->app_ai_enabled,
                'maintenance_message' => $settings->maintenance_message,
                'credit_face_value_vnd' => (float) $settings->credit_face_value_vnd,
                'default_margin_pct' => (float) $settings->default_margin_pct,
                'updated_at' => $settings->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app_ai_enabled' => ['nullable', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:255'],
            'credit_face_value_vnd' => ['nullable', 'numeric', 'min:0.1', 'max:100000'],
            'default_margin_pct' => ['nullable', 'numeric', 'min:0', 'max:0.95'],
            'recalculate_models' => ['nullable', 'boolean'],
        ]);

        $result = $this->service->updateSystemSettings($validated, $request->user(), $request->ip());
        $settings = $result['settings'];

        return response()->json([
            'message' => 'Đã cập nhật cài đặt hệ thống AI & quy đổi Credit.',
            'data' => [
                'app_ai_enabled' => (bool) $settings->app_ai_enabled,
                'maintenance_message' => $settings->maintenance_message,
                'credit_face_value_vnd' => (float) $settings->credit_face_value_vnd,
                'default_margin_pct' => (float) $settings->default_margin_pct,
                'updated_at' => $settings->updated_at?->toIso8601String(),
                'recalculated_models' => $result['recalculated_models'],
            ],
        ]);
    }

    public function providers(): JsonResponse
    {
        $providers = $this->service->listProviders();

        return response()->json([
            'data' => $providers->map(fn (AiProvider $p) => $this->formatProvider($p))->values(),
        ]);
    }

    public function updateProvider(Request $request, AiProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'monthly_budget_vnd' => ['nullable', 'numeric', 'min:0'],
            'alert_threshold_pct' => ['nullable', 'numeric', 'min:0.1', 'max:1'],
            'health_status' => ['nullable', 'string', Rule::in([
                AiProvider::HEALTH_OK,
                AiProvider::HEALTH_LOW_CREDIT,
                AiProvider::HEALTH_ERROR,
                AiProvider::HEALTH_DISABLED,
            ])],
            'last_error_message' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->service->updateProvider($provider, $validated, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã cập nhật cấu hình nhà cung cấp {$updated->provider_name}.",
            'data' => $this->formatProvider($updated),
        ]);
    }

    public function toggleProvider(Request $request, AiProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->service->toggleProvider($provider, $validated['is_active'] ?? null, $request->user(), $request->ip());

        return response()->json([
            'message' => $updated->is_active ? "Đã bật nhà cung cấp {$updated->provider_name}." : "Đã tắt nhà cung cấp {$updated->provider_name}.",
            'data' => $this->formatProvider($updated),
        ]);
    }

    public function resetProviderBudget(Request $request, AiProvider $provider): JsonResponse
    {
        $updated = $this->service->resetProviderBudget($provider, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã đặt lại hạn mức chi tiêu tháng cho {$updated->provider_name}.",
            'data' => $this->formatProvider($updated),
        ]);
    }

    public function models(Request $request): JsonResponse
    {
        $models = $this->service->listModels($request->only(['task_type', 'provider_id']));
        $settings = $this->service->getSystemSettings();

        return response()->json([
            'data' => [
                'models' => $models->map(fn (AiModel $m) => $this->formatModel($m))->values(),
                'settings' => [
                    'credit_face_value_vnd' => (float) $settings->credit_face_value_vnd,
                    'default_margin_pct' => (float) $settings->default_margin_pct,
                ],
                'task_types' => [
                    ['value' => AiModel::TASK_CHAT, 'label' => 'Chat / Kịch bản / Đạo diễn (Gemini - 0 Credit user)'],
                    ['value' => AiModel::TASK_PORTRAIT, 'label' => 'Stage 4: Tạo ảnh nhân vật (Portrait)'],
                    ['value' => AiModel::TASK_FRAME, 'label' => 'Stage 6: Tạo ảnh khung hình (Frames)'],
                    ['value' => AiModel::TASK_TTS, 'label' => 'Stage 7: Lồng tiếng (TTS)'],
                    ['value' => AiModel::TASK_VIDEO, 'label' => 'Stage 8a: Tạo Video từng cú máy'],
                    ['value' => AiModel::TASK_EXPORT, 'label' => 'Stage 8b: Xuất Video hoàn chỉnh'],
                ],
                'drivers' => [
                    ['value' => 'gemini', 'label' => 'Google Gemini (Chat & Ảnh Multimodal)'],
                    ['value' => 'kie', 'label' => 'Kie.ai (Nano Banana 3 & Gemini Omni Video)'],
                    ['value' => 'cloudflare', 'label' => 'Cloudflare Workers AI (Flux 1 / Flux 2)'],
                    ['value' => 'resona', 'label' => 'Resona TTS v2 (Giọng nói)'],
                    ['value' => 'json2video', 'label' => 'JSON2Video (Motion Economy & Ghép phim)'],
                    ['value' => 'huggingface', 'label' => 'Hugging Face Wan (Video I2V)'],
                    ['value' => 'heygen', 'label' => 'HeyGen (Video & Lip-Sync)'],
                ],
            ],
        ]);
    }

    public function storeModel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:ai_providers,id'],
            'task_type' => ['required', 'string', Rule::in(AiModel::TASK_TYPES)],
            'driver_key' => ['required', 'string', Rule::in(['gemini', 'kie', 'cloudflare', 'resona', 'json2video', 'huggingface', 'heygen'])],
            'model_code' => ['required', 'string', 'max:100'],
            'display_name' => ['required', 'string', 'max:100'],
            'provider_cost_vnd' => ['required', 'numeric', 'min:0'],
            'margin_pct' => ['nullable', 'numeric', 'min:0', 'max:0.95'],
            'pricing_unit' => ['nullable', 'string', Rule::in(['per_clip', 'per_5s', 'per_second', 'per_1k_chars', 'per_job', 'per_turn'])],
            'tier' => ['nullable', 'string', 'max:20'],
            'credits_per_unit' => ['nullable', 'integer', 'min:0'],
            'is_default_for_task' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'config_json' => ['nullable', 'array'],
        ]);

        $created = $this->service->createModel($validated, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã thêm model {$created->display_name} ({$created->credits_per_unit} Credit/đơn vị).",
            'data' => $this->formatModel($created),
        ], 201);
    }

    public function updateModel(Request $request, AiModel $model): JsonResponse
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:ai_providers,id'],
            'task_type' => ['nullable', 'string', Rule::in(AiModel::TASK_TYPES)],
            'driver_key' => ['nullable', 'string', Rule::in(['gemini', 'kie', 'cloudflare', 'resona', 'json2video', 'huggingface', 'heygen'])],
            'model_code' => ['nullable', 'string', 'max:100'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'provider_cost_vnd' => ['nullable', 'numeric', 'min:0'],
            'margin_pct' => ['nullable', 'numeric', 'min:0', 'max:0.95'],
            'pricing_unit' => ['nullable', 'string', Rule::in(['per_clip', 'per_5s', 'per_second', 'per_1k_chars', 'per_job', 'per_turn'])],
            'tier' => ['nullable', 'string', 'max:20'],
            'credits_per_unit' => ['nullable', 'integer', 'min:0'],
            'is_default_for_task' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'config_json' => ['nullable', 'array'],
        ]);

        $updated = $this->service->updateModel($model, $validated, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã cập nhật model {$updated->display_name}.",
            'data' => $this->formatModel($updated),
        ]);
    }

    public function toggleModel(Request $request, AiModel $model): JsonResponse
    {
        $validated = $request->validate(['is_active' => ['nullable', 'boolean']]);
        $updated = $this->service->toggleModel($model, $validated['is_active'] ?? null, $request->user(), $request->ip());

        return response()->json([
            'message' => $updated->is_active ? "Đã bật model {$updated->display_name}." : "Đã tắt model {$updated->display_name}.",
            'data' => $this->formatModel($updated),
        ]);
    }

    public function setDefaultModel(Request $request, AiModel $model): JsonResponse
    {
        $updated = $this->service->setDefaultModel($model, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã đặt {$updated->display_name} làm model mặc định cho tác vụ {$updated->task_type}.",
            'data' => $this->formatModel($updated),
        ]);
    }

    public function destroyModel(Request $request, AiModel $model): JsonResponse
    {
        $this->service->deleteModel($model, $request->user(), $request->ip());

        return response()->json(['message' => 'Đã xóa model AI.']);
    }

    public function usage(Request $request): JsonResponse
    {
        $result = $this->service->getUsageAnalytics(
            $request->only(['task_type', 'provider_id', 'user_id', 'status', 'date_from', 'date_to', 'q', 'per_page'])
        );

        return response()->json([
            'data' => [
                'summary' => $result['summary'],
                'recent_errors' => $result['recent_errors']->map(fn (AiUsageLog $log) => $this->formatUsageLog($log))->values(),
                'logs' => collect($result['logs']->items())->map(fn (AiUsageLog $log) => $this->formatUsageLog($log))->values(),
                'meta' => [
                    'current_page' => $result['logs']->currentPage(),
                    'last_page' => $result['logs']->lastPage(),
                    'per_page' => $result['logs']->perPage(),
                    'total' => $result['logs']->total(),
                ],
            ],
        ]);
    }

    public function creditTransactions(Request $request): JsonResponse
    {
        $paginator = $this->service->listCreditTransactions(
            $request->only(['type', 'task_type', 'user_id', 'q', 'per_page'])
        );

        return response()->json([
            'data' => collect($paginator->items())->map(fn (CreditTransaction $tx) => [
                'id' => $tx->id,
                'type' => $tx->type,
                'task_type' => $tx->task_type,
                'provider_cost_vnd' => (float) $tx->provider_cost_vnd,
                'plan_credits_change' => (int) $tx->plan_credits_change,
                'held_plan_credits_change' => (int) $tx->held_plan_credits_change,
                'usable_credits_change' => (int) $tx->usable_credits_change,
                'held_credits_change' => (int) $tx->held_credits_change,
                'plan_credits_after' => (int) $tx->plan_credits_after,
                'usable_credits_after' => (int) $tx->usable_credits_after,
                'unique_key' => $tx->unique_key,
                'user' => $tx->wallet?->user ? [
                    'id' => $tx->wallet->user->id,
                    'full_name' => $tx->wallet->user->full_name,
                    'email' => $tx->wallet->user->email,
                ] : null,
                'created_at' => $tx->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function reservations(Request $request): JsonResponse
    {
        $result = $this->service->listReservationsAndDeductions(
            $request->only(['status', 'task_type', 'q', 'per_page'])
        );

        return response()->json([
            'data' => [
                'summary' => $result['summary'],
                'reservations' => $result['items'],
                'meta' => [
                    'current_page' => $result['paginator']->currentPage(),
                    'last_page' => $result['paginator']->lastPage(),
                    'per_page' => $result['paginator']->perPage(),
                    'total' => $result['paginator']->total(),
                ],
            ],
        ]);
    }

    public function releaseReservation(Request $request, CreditReservation $reservation): JsonResponse
    {
        $released = $this->service->releaseReservationManually($reservation, $request->user(), $request->ip());

        return response()->json([
            'message' => 'Đã hoàn trả toàn bộ Điểm đang tạm giữ về ví người dùng.',
            'data' => [
                'id' => $released->id,
                'status' => $released->status,
                'held_amount' => (int) $released->held_amount,
                'finished_at' => $released->finished_at?->toIso8601String(),
            ],
        ]);
    }

    public function reconcileReservations(Request $request): JsonResponse
    {
        $count = $this->service->reconcileExpiredReservations($request->user(), $request->ip());

        return response()->json([
            'message' => $count > 0
                ? "Đã thu hồi và hoàn trả {$count} phiếu giữ cọc quá hạn."
                : 'Không có phiếu giữ cọc nào bị quá hạn.',
            'data' => [
                'released_count' => $count,
            ],
        ]);
    }

    public function creditPackages(Request $request): JsonResponse
    {
        $data = $this->service->listCreditPackagesAndPurchases($request->only(['per_page']));

        return response()->json([
            'data' => [
                'packages' => $data['packages']->map(fn (CreditPackage $pkg) => [
                    'id' => $pkg->id,
                    'code' => $pkg->code,
                    'name' => $pkg->name,
                    'price_vnd' => (float) $pkg->price_vnd,
                    'credit_amount' => (int) $pkg->credit_amount,
                    'is_featured' => (bool) $pkg->is_featured,
                    'is_active' => (bool) $pkg->is_active,
                ])->values(),
                'purchases' => collect($data['purchases']->items())->map(fn ($p) => [
                    'id' => $p->id,
                    'order_code' => $p->order_code,
                    'user' => $p->user ? [
                        'id' => $p->user->id,
                        'full_name' => $p->user->full_name,
                        'email' => $p->user->email,
                    ] : null,
                    'package_name' => $p->creditPackage?->name,
                    'credit_amount' => (int) ($p->creditPackage?->credit_amount ?? 0),
                    'amount_paid' => (float) $p->amount_paid,
                    'received_amount' => (float) $p->received_amount,
                    'payment_status' => $p->payment_status,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                    'created_at' => $p->created_at?->toIso8601String(),
                ])->values(),
                'meta' => [
                    'current_page' => $data['purchases']->currentPage(),
                    'last_page' => $data['purchases']->lastPage(),
                    'per_page' => $data['purchases']->perPage(),
                    'total' => $data['purchases']->total(),
                ],
            ],
        ]);
    }

    public function storeCreditPackage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:credit_packages,code'],
            'name' => ['required', 'string', 'max:100'],
            'price_vnd' => ['required', 'numeric', 'min:1000'],
            'credit_amount' => ['required', 'integer', 'min:1'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $pkg = $this->service->upsertCreditPackage(null, $validated, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã tạo gói nạp Credit {$pkg->name}.",
            'data' => $pkg,
        ], 201);
    }

    public function updateCreditPackage(Request $request, CreditPackage $package): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('credit_packages', 'code')->ignore($package->id)],
            'name' => ['required', 'string', 'max:100'],
            'price_vnd' => ['required', 'numeric', 'min:1000'],
            'credit_amount' => ['required', 'integer', 'min:1'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $pkg = $this->service->upsertCreditPackage($package, $validated, $request->user(), $request->ip());

        return response()->json([
            'message' => "Đã cập nhật gói nạp Credit {$pkg->name}.",
            'data' => $pkg,
        ]);
    }

    private function formatProvider(AiProvider $p): array
    {
        $monthly = $p->monthly_budget_vnd !== null ? (float) $p->monthly_budget_vnd : null;
        $used = (float) ($p->used_budget_vnd ?? 0);

        return [
            'id' => $p->id,
            'provider_name' => $p->provider_name,
            'is_active' => (bool) $p->is_active,
            'monthly_budget_vnd' => $monthly,
            'used_budget_vnd' => $used,
            'remaining_budget_vnd' => $monthly !== null ? max(0.0, round($monthly - $used, 2)) : null,
            'usage_percent' => ($monthly !== null && $monthly > 0) ? min(100.0, round(($used / $monthly) * 100, 1)) : 0.0,
            'alert_threshold_pct' => (float) ($p->alert_threshold_pct ?? 0.8),
            'health_status' => $p->health_status ?: AiProvider::HEALTH_OK,
            'last_error_message' => $p->last_error_message,
            'budget_reset_at' => $p->budget_reset_at?->toIso8601String(),
            'models_count' => (int) ($p->models_count ?? 0),
        ];
    }

    private function formatModel(AiModel $m): array
    {
        return [
            'id' => $m->id,
            'provider_id' => $m->provider_id,
            'provider_name' => $m->provider?->provider_name,
            'model_code' => $m->model_code,
            'display_name' => $m->display_name,
            'model_type' => $m->model_type,
            'task_type' => $m->task_type,
            'driver_key' => $m->driver_key ?: $m->provider?->provider_name,
            'is_default_for_task' => (bool) $m->is_default_for_task,
            'tier' => $m->tier,
            'credits_per_unit' => (int) $m->credits_per_unit,
            'provider_cost_vnd' => (float) ($m->provider_cost_vnd ?? 0),
            'margin_pct' => $m->margin_pct !== null ? (float) $m->margin_pct : null,
            'pricing_unit' => $m->pricing_unit ?: 'per_clip',
            'is_active' => (bool) $m->is_active,
            'sort_order' => (int) $m->sort_order,
            'config_json' => $m->config_json,
        ];
    }

    private function formatUsageLog(AiUsageLog $log): array
    {
        return [
            'id' => $log->id,
            'task_type' => $log->task_type,
            'credits_charged' => (int) $log->credits_charged,
            'provider_cost_vnd' => (float) $log->provider_cost_vnd,
            'status' => $log->status,
            'error_message' => $log->error_message,
            'user' => $log->user ? [
                'id' => $log->user->id,
                'full_name' => $log->user->full_name,
                'email' => $log->user->email,
            ] : null,
            'project' => $log->project ? [
                'id' => $log->project->id,
                'title' => $log->project->title,
            ] : null,
            'provider_name' => $log->provider?->provider_name,
            'model_code' => $log->model?->model_code,
            'model_display_name' => $log->model?->display_name,
            'ai_job_id' => $log->ai_job_id,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}

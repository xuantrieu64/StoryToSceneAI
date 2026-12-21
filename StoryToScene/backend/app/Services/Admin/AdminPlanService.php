<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\Plan\PlanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminPlanService
{
    public function __construct(
        private readonly PlanService $planService,
    ) {}

    /**
     * Danh sách gói cước (kèm số lượng đơn hàng & user quota đang gắn gói).
     *
     * @param  array{q?: string|null, status?: string|null}  $filters
     * @return Collection<int, Plan>
     */
    public function listPlans(array $filters = []): Collection
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');

        $query = Plan::query()
            ->withCount(['userSubscriptions', 'userQuotas'])
            ->orderBy('price_vnd')
            ->orderBy('id');

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPlan(array $data, User $actor, ?string $ip = null): Plan
    {
        $plan = DB::transaction(function () use ($data, $actor, $ip): Plan {
            $created = Plan::query()->create($this->buildPayload($data));

            $this->recordAudit($actor, $created, 'admin.plan.created', $ip, [
                'code' => $created->code,
                'name' => $created->name,
                'price_vnd' => (float) $created->price_vnd,
            ]);

            return $created;
        });

        $this->planService->clearCache();

        return $plan->loadCount(['userSubscriptions', 'userQuotas']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePlan(Plan $plan, array $data, User $actor, ?string $ip = null): Plan
    {
        $payload = $this->buildPayload($data);

        if ($plan->isFreeDefault()) {
            if ($payload['code'] !== Plan::CODE_FREE) {
                throw ValidationException::withMessages([
                    'code' => [__('Không thể đổi mã gói Free mặc định của hệ thống.')],
                ]);
            }

            if ((float) $payload['price_vnd'] > 0) {
                throw ValidationException::withMessages([
                    'price_vnd' => [__('Gói Free mặc định phải có giá bằng 0 VNĐ.')],
                ]);
            }

            if (! $payload['is_active']) {
                throw $this->errorResponse(
                    422,
                    'cannot_deactivate_default_free',
                    __('Không thể ngừng hoạt động gói Free mặc định của hệ thống.'),
                    ['is_active' => [__('Không thể ngừng hoạt động gói Free mặc định của hệ thống.')]]
                );
            }
        }

        $updated = DB::transaction(function () use ($plan, $payload, $actor, $ip): Plan {
            $before = [
                'code' => $plan->code,
                'name' => $plan->name,
                'price_vnd' => (float) $plan->price_vnd,
                'is_active' => (bool) $plan->is_active,
            ];

            $plan->update($payload);

            $this->recordAudit($actor, $plan, 'admin.plan.updated', $ip, [
                'before' => $before,
                'after' => [
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'price_vnd' => (float) $plan->price_vnd,
                    'is_active' => (bool) $plan->is_active,
                ],
            ]);

            return $plan->fresh();
        });

        $this->planService->clearCache();

        return $updated->loadCount(['userSubscriptions', 'userQuotas']);
    }

    public function toggleStatus(Plan $plan, ?bool $targetState, User $actor, ?string $ip = null): Plan
    {
        $next = $targetState ?? ! $plan->is_active;

        if ($plan->isFreeDefault() && ! $next) {
            throw $this->errorResponse(
                422,
                'cannot_deactivate_default_free',
                __('Không thể ngừng hoạt động gói Free mặc định của hệ thống.'),
                ['is_active' => [__('Không thể ngừng hoạt động gói Free mặc định của hệ thống.')]]
            );
        }

        $updated = DB::transaction(function () use ($plan, $next, $actor, $ip): Plan {
            $plan->update(['is_active' => $next]);

            $this->recordAudit($actor, $plan, 'admin.plan.toggled', $ip, [
                'code' => $plan->code,
                'is_active' => $next,
            ]);

            return $plan->fresh();
        });

        $this->planService->clearCache();

        return $updated->loadCount(['userSubscriptions', 'userQuotas']);
    }

    public function deletePlan(Plan $plan, User $actor, ?string $ip = null): void
    {
        if ($plan->isFreeDefault()) {
            throw $this->errorResponse(
                422,
                'cannot_delete_default_free',
                __('Không thể xóa gói Free mặc định của hệ thống.')
            );
        }

        $subscriptionsCount = $plan->userSubscriptions()->count();
        $quotasCount = $plan->userQuotas()->count();

        if ($subscriptionsCount > 0 || $quotasCount > 0) {
            throw $this->errorResponse(
                409,
                'plan_in_use',
                __('Gói đang được :users người dùng và :orders đơn hàng tham chiếu nên không thể xóa. Hãy ngừng hoạt động thay vì xóa.', [
                    'users' => $quotasCount,
                    'orders' => $subscriptionsCount,
                ])
            );
        }

        DB::transaction(function () use ($plan, $actor, $ip): void {
            $this->recordAudit($actor, $plan, 'admin.plan.deleted', $ip, [
                'code' => $plan->code,
                'name' => $plan->name,
                'price_vnd' => (float) $plan->price_vnd,
            ]);

            $plan->delete();
        });

        $this->planService->clearCache();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data): array
    {
        return [
            'code' => mb_strtolower(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'price_vnd' => (int) $data['price_vnd'],
            'duration_days' => (int) $data['duration_days'],
            'max_active_projects' => (int) $data['max_active_projects'],
            'max_story_words' => (int) $data['max_story_words'],
            'max_script_chars' => (int) $data['max_script_chars'],
            'daily_ai_chats_limit' => (int) $data['daily_ai_chats_limit'],
            'daily_std_images_limit' => (int) $data['daily_std_images_limit'],
            'daily_prem_images_limit' => (int) $data['daily_prem_images_limit'],
            'voice_chars_per_cycle' => (int) $data['voice_chars_per_cycle'],
            'included_video_credits' => (int) $data['included_video_credits'],
            'is_active' => (bool) $data['is_active'],
        ];
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     */
    private function errorResponse(int $status, string $code, string $message, ?array $errors = null): HttpResponseException
    {
        $payload = [
            'code' => $code,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return new HttpResponseException(response()->json($payload, $status));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function recordAudit(User $actor, Plan $plan, string $action, ?string $ip, array $meta = []): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'project_id' => null,
            'action' => $action,
            'entity_name' => 'plans',
            'entity_id' => (string) $plan->id,
            'ip_address' => $ip,
            'meta_json' => $meta,
        ]);
    }
}

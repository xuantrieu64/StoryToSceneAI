<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminPlanRequest;
use App\Http\Requests\Admin\UpdateAdminPlanRequest;
use App\Http\Resources\Admin\AdminPlanResource;
use App\Models\Plan;
use App\Services\Admin\AdminPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị danh mục gói cước (yêu cầu auth:sanctum + admin). */
class AdminPlanController extends Controller
{
    public function __construct(private readonly AdminPlanService $plans) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
        ]);

        return AdminPlanResource::collection($this->plans->listPlans($filters));
    }

    public function show(Plan $plan): AdminPlanResource
    {
        return new AdminPlanResource($plan->loadCount(['userSubscriptions', 'userQuotas']));
    }

    public function store(StoreAdminPlanRequest $request): JsonResponse
    {
        $created = $this->plans->createPlan($request->validated(), $request->user(), $request->ip());

        return (new AdminPlanResource($created))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminPlanRequest $request, Plan $plan): AdminPlanResource
    {
        $updated = $this->plans->updatePlan($plan, $request->validated(), $request->user(), $request->ip());

        return new AdminPlanResource($updated);
    }

    public function toggle(Request $request, Plan $plan): AdminPlanResource
    {
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->plans->toggleStatus(
            $plan,
            array_key_exists('is_active', $data) && $data['is_active'] !== null ? (bool) $data['is_active'] : null,
            $request->user(),
            $request->ip(),
        );

        return new AdminPlanResource($updated);
    }

    public function destroy(Request $request, Plan $plan): JsonResponse
    {
        $this->plans->deletePlan($plan, $request->user(), $request->ip());

        return response()->json(['message' => __('Đã xóa gói cước.')]);
    }
}

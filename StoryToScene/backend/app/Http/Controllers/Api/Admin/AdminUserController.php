<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustUserCreditsRequest;
use App\Http\Requests\Admin\BulkUserActionRequest;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Http\Resources\Admin\AdminUserDetailResource;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị người dùng & theo dõi trạng thái online (yêu cầu auth:sanctum + admin). */
class AdminUserController extends Controller
{
    public function __construct(private readonly AdminUserService $users)
    {
    }

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => $this->users->getStats(),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in([...User::STATUSES, 'trashed', 'restricted'])],
            'role' => ['nullable', 'string', Rule::in(User::ROLES)],
            'plan_code' => ['nullable', 'string', 'max:50'],
            'online_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return AdminUserResource::collection($this->users->listUsers($filters));
    }

    public function show(User $user): AdminUserDetailResource
    {
        return new AdminUserDetailResource($this->users->getUserDetail($user));
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $created = $this->users->createUser($request->validated(), $request->user(), $request->ip());

        return (new AdminUserResource($created))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminUserRequest $request, User $user): AdminUserResource
    {
        $updated = $this->users->updateUser($user, $request->validated(), $request->user(), $request->ip());

        return new AdminUserResource($updated);
    }

    public function updateStatus(Request $request, User $user): AdminUserResource
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(User::STATUSES)],
        ]);

        $updated = $this->users->updateStatus($user, $data['status'], $request->user(), $request->ip());

        return new AdminUserResource($updated);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->boolean('force') && $user->trashed()) {
            $this->users->forceDeleteUser($user, $request->user());

            return response()->json(['message' => __('Đã xóa vĩnh viễn tài khoản.')]);
        }

        $this->users->softDeleteUser($user, $request->user(), $request->ip());

        return response()->json(['message' => __('Đã chuyển người dùng vào thùng rác.')]);
    }

    public function restore(Request $request, User $user): AdminUserResource
    {
        $restored = $this->users->restoreUser($user, $request->user(), $request->ip());

        return new AdminUserResource($restored);
    }

    public function revokeSessions(Request $request, User $user): AdminUserResource
    {
        $updated = $this->users->revokeSessions(
            $user,
            $request->user(),
            $request->user()->currentAccessToken()?->id,
            $request->ip(),
        );

        return new AdminUserResource($updated);
    }

    public function disableTwoFactor(Request $request, User $user): AdminUserResource
    {
        $updated = $this->users->disableTwoFactor($user, $request->user(), $request->ip());

        return new AdminUserResource($updated);
    }

    public function adjustCredits(AdjustUserCreditsRequest $request, User $user): AdminUserResource
    {
        $data = $request->validated();
        $updated = $this->users->adjustCredits(
            $user,
            (int) $data['amount'],
            $data['reason'] ?? null,
            $request->user(),
            $request->ip(),
        );

        return new AdminUserResource($updated);
    }

    public function bulkAction(BulkUserActionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $affected = $this->users->bulkAction(
            array_map('intval', $data['ids']),
            $data['action'],
            $request->user(),
            $request->ip(),
        );

        return response()->json([
            'message' => __('Đã áp dụng thao tác cho :count tài khoản.', ['count' => $affected]),
            'affected' => $affected,
        ]);
    }
}

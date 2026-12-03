<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\User;
use App\Services\Auth\AuthErrorCode;
use App\Services\Auth\AuthException;
use App\Services\Project\ProjectService;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function index(\Illuminate\Http\Request $request, ProjectService $projects): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::TOKEN_INVALID, 'Access token không hợp lệ.', 401);
        }

        $result = $projects->listForUser($user);

        return response()->json([
            'projects' => ProjectResource::collection($result['projects']),
            'quota' => $result['quota'],
        ]);
    }

    public function store(StoreProjectRequest $request, ProjectService $projects): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::TOKEN_INVALID, 'Access token không hợp lệ.', 401);
        }

        $project = $projects->create($user, $request->validated());

        return response()->json([
            'project' => new ProjectResource($project),
        ], 201);
    }

    public function update(UpdateProjectRequest $request, int $project, ProjectService $projects): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::TOKEN_INVALID, 'Access token không hợp lệ.', 401);
        }

        $updated = $projects->update($user, $project, $request->validated());

        return response()->json([
            'project' => new ProjectResource($updated),
        ]);
    }

    public function destroy(\Illuminate\Http\Request $request, int $project, ProjectService $projects): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::TOKEN_INVALID, 'Access token không hợp lệ.', 401);
        }

        $projects->delete($user, $project);

        return response()->json([
            'message' => 'Đã xóa dự án.',
        ]);
    }
}

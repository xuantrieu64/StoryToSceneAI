<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectContextResource;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\Project\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ProjectController extends Controller
{
    public function __construct(private ProjectService $projectService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'search', 'per_page']);
        $user = $request->user();
        $projects = $this->projectService->listProjects($user, $filters);

        return response()->json([
            'data' => ProjectResource::collection($projects->items()),
            'meta' => [
                'current_page' => $projects->currentPage(),
                'last_page' => $projects->lastPage(),
                'per_page' => $projects->perPage(),
                'total' => $projects->total(),
            ],
            'quota' => $this->projectService->getProjectQuota($user),
        ]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $project = $this->projectService->getProject($request->user(), $project);

        return response()->json([
            'message' => 'Lấy chi tiết dự án thành công.',
            'project' => new ProjectResource($project),
        ]);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $user = $request->user();
        $project = $this->projectService->createProject(
            $user,
            $request->validated()
        );

        // Load relationships để trả về Resource đầy đủ
        $project->load(['visualStyle', 'storytellingStyle', 'context'])->loadCount(['chapters', 'episodes']);

        return response()->json([
            'message' => 'Tạo dự án thành công.',
            'data' => new ProjectResource($project),
            'quota' => $this->projectService->getProjectQuota($user),
        ], 201);
    }


    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $updated = $this->projectService->updateProject($request->user(), $project, $request->validated());

        return response()->json([
            'message' => 'Cập nhật dự án thành công.',
            'data' => new ProjectResource($updated),
        ]);
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        $this->projectService->deleteProject($user, $project);

        return response()->json([
            'message' => 'Xóa dự án thành công.',
            'quota' => $this->projectService->getProjectQuota($user),
        ], 200);
    }

    public function suggestContext(Request $request, Project $project): JsonResponse
    {
        try {
            $result = $this->projectService->suggestContext($request->user(), $project);

            return response()->json([
                'message' => 'AI đã đề xuất bối cảnh từ truyện.',
                'data' => new ProjectContextResource($result['context']),
                'quota' => $result['quota'],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'context_suggest_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
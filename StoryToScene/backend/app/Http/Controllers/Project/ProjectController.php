<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\Project\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function __construct(private ProjectService $projectService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'search', 'per_page']);
        $projects = $this->projectService->listProjects($request->user(), $filters);

        return response()->json([
            'data' => ProjectResource::collection($projects->items()),
            'meta' => [
                'current_page' => $projects->currentPage(),
                'last_page' => $projects->lastPage(),
                'per_page' => $projects->perPage(),
                'total' => $projects->total(),
            ],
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
        $project = $this->projectService->createProject(
            $request->user(),
            $request->validated()
        );

        // Load relationships để trả về Resource đầy đủ
        $project->load(['visualStyle', 'storytellingStyle', 'context'])->loadCount(['chapters', 'episodes']);

        return response()->json([
            'message' => 'Tạo dự án thành công.',
            'data' => new ProjectResource($project)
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
        $this->projectService->deleteProject($request->user(), $project);

        return response()->json([
            'message' => 'Xóa dự án thành công.',
        ], 200);
    }
}
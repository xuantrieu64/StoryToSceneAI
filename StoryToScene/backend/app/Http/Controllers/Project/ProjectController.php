<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Services\Project\ProjectService;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function __construct(private ProjectService $service) {}

    public function index(Request $request)
    {
        $result = $this->service->listForUser(
            $request->user(),
            $request->only('q', 'status', 'per_page'),
        );

        $paginator = $result['projects'];

        return response()->json([
            'data'  => ProjectResource::collection($paginator->items())->resolve(),
            'meta'  => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
            'quota' => $result['quota'],
        ]);
    }

    public function store(StoreProjectRequest $request)
    {
        $project = $this->service->create($request->user(), $request->validated());

        return (new ProjectResource($project))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProjectRequest $request, int $project)
    {
        $updated = $this->service->update(
            $request->user(),
            $project,
            $request->validated(),
        );

        return new ProjectResource($updated);
    }

    public function destroy(Request $request, int $project)
    {
        $this->service->delete($request->user(), $project);

        return response()->noContent();
    }
}
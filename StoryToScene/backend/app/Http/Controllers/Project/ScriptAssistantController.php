<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\ScriptAssistant\MemoryActionRequest;
use App\Http\Requests\ScriptAssistant\SendMessageRequest;
use App\Http\Requests\ScriptAssistant\UpdateOutlineRequest;
use App\Http\Requests\ScriptAssistant\UpdateStrategyRequest;
use App\Models\Episode;
use App\Models\Project;
use App\Services\ScriptAssistant\ScriptAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ScriptAssistantController extends Controller
{
    public function __construct(private ScriptAssistantService $service)
    {
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $data = $this->service->getWorkspaceState($request->user(), $project);

        return response()->json(['data' => $data]);
    }

    public function sendMessage(SendMessageRequest $request, Project $project): JsonResponse
    {
        try {
            $data = $this->service->sendMessage(
                $request->user(),
                $project,
                $request->validated('message')
            );

            return response()->json([
                'message' => 'Trợ lý kịch bản đã phản hồi.',
                'data' => $data,
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'gemini_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function updateOutline(UpdateOutlineRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->updateOutline($request->user(), $project, $request->validated());

        return response()->json([
            'message' => 'Đã cập nhật khung truyện.',
            'data' => $data,
        ]);
    }

    public function updateStrategy(UpdateStrategyRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->updateStrategy($request->user(), $project, $request->validated());

        return response()->json([
            'message' => 'Đã cập nhật chiến lược chuyển thể.',
            'data' => $data,
        ]);
    }

    public function updateEpisodeScript(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'scenes' => ['nullable', 'array'],
        ]);

        $data = $this->service->updateEpisodeScript($request->user(), $project, $episode, $validated);

        return response()->json([
            'message' => 'Đã cập nhật kịch bản tập.',
            'data' => $data,
        ]);
    }

    public function destroyEpisode(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $data = $this->service->deleteEpisode($request->user(), $project, $episode);

        return response()->json([
            'message' => 'Đã xóa tập kịch bản.',
            'data' => $data,
        ]);
    }

    public function memoryAction(MemoryActionRequest $request, Project $project): JsonResponse
    {
        $data = $this->service->handleMemoryAction(
            $request->user(),
            $project,
            $request->validated('action')
        );

        return response()->json([
            'message' => 'Đã cập nhật bộ nhớ trợ lý.',
            'data' => $data,
        ]);
    }
}

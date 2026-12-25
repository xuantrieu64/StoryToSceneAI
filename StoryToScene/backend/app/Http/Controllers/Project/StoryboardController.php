<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storyboard\DirectorChatRequest;
use App\Http\Requests\Storyboard\UpdateShotRequest;
use App\Http\Resources\StoryboardResource;
use App\Models\Episode;
use App\Models\Project;
use App\Services\Storyboard\StoryboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class StoryboardController extends Controller
{
    public function __construct(private StoryboardService $storyboardService) {}

    public function workspace(Request $request, Project $project): JsonResponse
    {
        $data = $this->storyboardService->getWorkspaceData($request->user(), $project);

        return response()->json([
            'data' => [
                'project_aspect_ratio' => $data['project_aspect_ratio'] ?? ($project->aspect_ratio ?: '16:9'),
                'episodes' => $data['episodes']->map(fn (Episode $episode) => [
                    'id' => (string) $episode->id,
                    'episode_number' => (int) $episode->episode_number,
                    'title' => $episode->title,
                    'has_script_content' => ($episode->activeScriptVersion?->scenes->isNotEmpty()) ?? false,
                    'storyboard' => $episode->storyboard ? new StoryboardResource($episode->storyboard) : null,
                ])->values(),
                'messages' => $data['messages'],
                'quota' => $data['quota'],
                'gemini_configured' => $data['gemini_configured'],
                'chat_models' => $data['chat_models'],
            ],
        ]);
    }

    public function show(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $storyboard = $this->storyboardService->getEpisodeStoryboard($request->user(), $project, $episode);

        return response()->json([
            'data' => $storyboard ? new StoryboardResource($storyboard) : null,
        ]);
    }

    public function generate(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $validated = $request->validate([
            'model_code' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $result = $this->storyboardService->generateForEpisode(
                $request->user(),
                $project,
                $episode,
                $validated['model_code'] ?? null
            );

            return response()->json([
                'message' => 'Lập bảng phân cảnh thành công.',
                'data' => [
                    'storyboard' => new StoryboardResource($result['storyboard']),
                    'quota' => $result['quota'],
                    'used_model' => $result['used_model'],
                ],
            ]);
        } catch (RuntimeException $e) {
            $isOverloaded = str_contains($e->getMessage(), 'quá tải') || str_contains($e->getMessage(), '(503)') || str_contains($e->getMessage(), '(429)');

            return response()->json([
                'code' => $isOverloaded ? 'gemini_overloaded' : 'gemini_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function updateShot(
        UpdateShotRequest $request,
        Project $project,
        Episode $episode,
        int $shotNumber
    ): JsonResponse {
        $storyboard = $this->storyboardService->updateShot(
            $request->user(),
            $project,
            $episode,
            $shotNumber,
            $request->validated()
        );

        return response()->json([
            'message' => "Đã cập nhật cú máy {$shotNumber}.",
            'data' => new StoryboardResource($storyboard),
        ]);
    }

    public function chat(
        DirectorChatRequest $request,
        Project $project,
        Episode $episode
    ): JsonResponse {
        try {
            $data = $this->storyboardService->chatWithDirector(
                $request->user(),
                $project,
                $episode,
                $request->validated('message'),
                $request->validated('model_code')
            );

            return response()->json([
                'message' => 'Trợ lý đạo diễn đã phản hồi.',
                'data' => [
                    'episodes' => $data['episodes']->map(fn (Episode $ep) => [
                        'id' => (string) $ep->id,
                        'episode_number' => (int) $ep->episode_number,
                        'title' => $ep->title,
                        'has_script_content' => ($ep->activeScriptVersion?->scenes->isNotEmpty()) ?? false,
                        'storyboard' => $ep->storyboard ? new StoryboardResource($ep->storyboard) : null,
                    ])->values(),
                    'messages' => $data['messages'],
                    'quota' => $data['quota'],
                ],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'gemini_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}

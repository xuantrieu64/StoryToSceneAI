<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storyboard\GenerateFramesRequest;
use App\Http\Resources\StoryboardResource;
use App\Models\Episode;
use App\Models\Project;
use App\Services\Storyboard\FrameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class FrameController extends Controller
{
    public function __construct(private FrameService $frameService)
    {
    }

    public function generate(
        GenerateFramesRequest $request,
        Project $project,
        Episode $episode
    ): JsonResponse {
        try {
            $aiJob = $this->frameService->dispatchGenerateFrames(
                $request->user(),
                $project,
                $episode,
                $request->validated('shot_numbers', []),
                $request->validated('tier')
            );
            $aiJob = $aiJob->fresh() ?? $aiJob;

            return response()->json([
                'message' => 'Đã đưa tác vụ tạo khung hình vào hàng đợi xử lý.',
                'data' => [
                    'job_id' => (string) $aiJob->id,
                    'id' => (string) $aiJob->id,
                    'job_type' => $aiJob->job_type,
                    'status' => $aiJob->status,
                    'progress' => (int) $aiJob->progress,
                ],
            ], 202);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'cloudflare_image_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function selectVariant(
        Request $request,
        Project $project,
        Episode $episode,
        int $shotNumber
    ): JsonResponse {
        $validated = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
        ]);

        $storyboard = $this->frameService->selectVariant(
            $request->user(),
            $project,
            $episode,
            $shotNumber,
            (int) $validated['variant_id']
        );

        return response()->json([
            'message' => "Đã chọn khung hình cho cú máy {$shotNumber}.",
            'data' => new StoryboardResource($storyboard),
        ]);
    }
}

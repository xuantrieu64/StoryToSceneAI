<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storyboard\GenerateFramesRequest;
use App\Http\Resources\ShotImageVariantResource;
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
            $result = $this->frameService->generateFrames(
                $request->user(),
                $project,
                $episode,
                $request->validated('shot_numbers', []),
                $request->validated('tier')
            );

            $count = $result['variants']->count();

            return response()->json([
                'message' => "Đã tạo {$count} khung hình bằng Cloudflare AI.",
                'data' => [
                    'storyboard' => new StoryboardResource($result['storyboard']),
                    'variants' => ShotImageVariantResource::collection($result['variants']),
                    'quota' => $result['quota'],
                    'skipped_due_to_quota' => $result['skipped_due_to_quota'],
                ],
            ], 201);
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

<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Resources\CreditWalletResource;
use App\Http\Resources\StoryboardResource;
use App\Models\Episode;
use App\Models\Project;
use App\Services\Billing\CreditWalletService;
use App\Services\Storyboard\VideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class VideoController extends Controller
{
    public function __construct(
        private VideoService $videoService,
        private CreditWalletService $creditWalletService,
    ) {}

    public function models(): JsonResponse
    {
        return response()->json([
            'data' => $this->videoService->listAvailableVideoModels(),
        ]);
    }

    public function generate(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $validated = $request->validate([
            'shot_numbers' => ['nullable', 'array'],
            'shot_numbers.*' => ['integer', 'min:1'],
            'model_code' => ['nullable', 'string', 'max:100'],
            'shot_models' => ['nullable', 'array'],
            'shot_models.*' => ['string', 'max:100'],
        ]);

        try {
            $result = $this->videoService->dispatchGenerateVideos(
                $request->user(),
                $project,
                $episode,
                $validated['shot_numbers'] ?? [],
                $validated['model_code'] ?? null,
                $validated['shot_models'] ?? []
            );

            $wallet = $this->creditWalletService->getOrCreateWallet($request->user());

            if ($result['already_up_to_date']) {
                return response()->json([
                    'message' => 'Tất cả cú máy đã có video khớp với khung hình, model và mô tả chuyển động hiện tại.',
                    'data' => [
                        'job_id' => null,
                        'id' => null,
                        'job_type' => 'generate_videos',
                        'status' => 'COMPLETED',
                        'progress' => 100,
                        'already_up_to_date' => true,
                        'allowed_shots' => 0,
                        'skipped_due_to_credits' => 0,
                        'skipped_missing_frame' => $result['skipped_missing_frame'],
                        'skipped_up_to_date' => $result['skipped_up_to_date'],
                        'reserved_credits' => 0,
                        'warnings' => $result['warnings'],
                        'wallet' => new CreditWalletResource($wallet),
                    ],
                ], 200);
            }

            $aiJob = $result['ai_job']->fresh() ?? $result['ai_job'];

            $message = "Đã đưa {$result['allowed_shots']} cú máy vào tạo video ({$result['reserved_credits']} Điểm).";
            if ($result['skipped_due_to_credits'] > 0) {
                $message .= " {$result['skipped_due_to_credits']} cú máy còn lại tạm bỏ qua do chưa đủ Điểm tạo video.";
            }

            return response()->json([
                'message' => $message,
                'data' => [
                    'job_id' => (string) $aiJob->id,
                    'id' => (string) $aiJob->id,
                    'job_type' => $aiJob->job_type,
                    'status' => $aiJob->status,
                    'progress' => (int) $aiJob->progress,
                    'already_up_to_date' => false,
                    'allowed_shots' => $result['allowed_shots'],
                    'skipped_due_to_credits' => $result['skipped_due_to_credits'],
                    'skipped_missing_frame' => $result['skipped_missing_frame'],
                    'skipped_up_to_date' => $result['skipped_up_to_date'],
                    'reserved_credits' => $result['reserved_credits'],
                    'warnings' => $result['warnings'],
                    'wallet' => new CreditWalletResource($wallet),
                ],
            ], 202);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'video_generation_error',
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

        $storyboard = $this->videoService->selectVariant(
            $request->user(),
            $project,
            $episode,
            $shotNumber,
            (int) $validated['variant_id']
        );

        return response()->json([
            'message' => "Đã chọn biến thể video cho cú máy {$shotNumber}.",
            'data' => new StoryboardResource($storyboard),
        ]);
    }
}

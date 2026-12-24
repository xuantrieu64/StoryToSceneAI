<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Resources\CreditWalletResource;
use App\Http\Resources\StoryboardResource;
use App\Models\AiJob;
use App\Models\Episode;
use App\Models\Project;
use App\Models\Storyboard;
use App\Services\Ai\AiQuotaService;
use App\Services\Billing\CreditWalletService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiJobController extends Controller
{
    public function __construct(
        private AiQuotaService $aiQuotaService,
        private CreditWalletService $creditWalletService,
    ) {}

    public function show(Request $request, Project $project, AiJob $aiJob): JsonResponse
    {
        if ((int) $project->user_id !== (int) $request->user()->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        if ((int) $aiJob->project_id !== (int) $project->id) {
            abort(404, 'Không tìm thấy tác vụ AI trong dự án này.');
        }

        $storyboard = null;
        $hasProgressOrCompleted = (int) $aiJob->progress > 0 || $aiJob->status === 'COMPLETED';
        if ($hasProgressOrCompleted) {
            $episodeId = (int) ($aiJob->payload_json['episode_id'] ?? $aiJob->subject_id ?? 0);
            if ($episodeId > 0) {
                $episode = Episode::where('id', $episodeId)
                    ->where('project_id', $project->id)
                    ->first();

                if ($episode) {
                    /** @var Storyboard|null $storyboard */
                    $storyboard = $episode->storyboard()
                        ->with([
                            'shots' => fn ($q) => $q->orderBy('order_index'),
                            'shots.scene',
                            'shots.assets.approvedImage',
                            'shots.activeImageVariant',
                            'shots.imageVariants',
                            'shots.activeVideoVariant.aiModel.provider',
                            'shots.videoVariants.aiModel.provider',
                            'shots.activeAudio.voice',
                        ])
                        ->first();
                }
            }
        }

        $quota = match ($aiJob->job_type) {
            'generate_frames' => $this->aiQuotaService->formatImageQuotaSummary($request->user()),
            'generate_voices' => $this->aiQuotaService->formatVoiceQuotaSummary($request->user()),
            default => null,
        };

        $wallet = $aiJob->job_type === 'generate_videos'
            ? new CreditWalletResource($this->creditWalletService->getOrCreateWallet($request->user()))
            : null;

        return response()->json([
            'data' => [
                'id' => (string) $aiJob->id,
                'job_type' => $aiJob->job_type,
                'status' => $aiJob->status,
                'progress' => (int) $aiJob->progress,
                'result_json' => $aiJob->result_json,
                'error_message' => $aiJob->error_message,
                'storyboard' => $storyboard ? new StoryboardResource($storyboard) : null,
                'quota' => $quota,
                'wallet' => $wallet,
            ],
        ]);
    }
}

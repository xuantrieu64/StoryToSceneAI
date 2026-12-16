<?php

namespace App\Services\Storyboard;

use App\Exceptions\QuotaExceededException;
use App\Jobs\GenerateShotVideosJob;
use App\Models\AiJob;
use App\Models\AiJobAttempt;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditReservation;
use App\Models\Episode;
use App\Models\Project;
use App\Models\Shot;
use App\Models\ShotVideoVariant;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\Ai\HeyGenService;
use App\Services\Billing\CreditWalletService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VideoService
{
    private const DEFAULT_MODEL_CODE = 'heygen-v2';

    public function __construct(
        private HeyGenService $heyGenService,
        private CreditWalletService $creditWalletService,
        private CloudinaryService $cloudinaryService,
        private VideoPromptSanitizer $promptSanitizer,
    ) {
    }

    /**
     * Pha 1: Pre-Flight Gate, tính hạn mức batch, đặt cọc Điểm tạo video và đẩy GenerateShotVideosJob vào Queue.
     *
     * @return array{
     *   ai_job: AiJob|null,
     *   already_up_to_date: bool,
     *   allowed_shots: int,
     *   skipped_due_to_credits: int,
     *   skipped_missing_frame: array<int, int>,
     *   skipped_up_to_date: array<int, int>,
     *   reserved_credits: int,
     *   warnings: array<int, string>
     * }
     */
    public function dispatchGenerateVideos(
        User $user,
        Project $project,
        Episode $episode,
        array $shotNumbers = []
    ): array {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.activeImageVariant',
                'shots.activeAudio',
                'shots.activeVideoVariant',
            ])
            ->first();

        if (!$storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng lập bảng phân cảnh trước khi tạo video.');
        }

        $normalizedShotNumbers = array_values(array_unique(array_map('intval', $shotNumbers)));
        $isExplicitSelection = !empty($normalizedShotNumbers);

        $targets = $isExplicitSelection
            ? $storyboard->shots->filter(fn (Shot $s) => in_array((int) $s->shot_number, $normalizedShotNumbers, true))->values()
            : $storyboard->shots->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy phù hợp trong bảng phân cảnh của tập này.');
        }

        $existingJob = AiJob::query()
            ->where('project_id', $project->id)
            ->where('job_type', 'generate_videos')
            ->where('subject_type', 'episode')
            ->where('subject_id', $episode->id)
            ->whereIn('status', ['QUEUED', 'RUNNING'])
            ->latest('created_at')
            ->first();

        if ($existingJob) {
            return [
                'ai_job' => $existingJob,
                'already_up_to_date' => false,
                'allowed_shots' => count($existingJob->payload_json['shot_numbers'] ?? []),
                'skipped_due_to_credits' => 0,
                'skipped_missing_frame' => [],
                'skipped_up_to_date' => [],
                'reserved_credits' => (int) ($existingJob->payload_json['reserved_credits'] ?? 0),
                'warnings' => [],
            ];
        }

        $project->loadMissing('context');
        $model = $this->resolveVideoModel();
        $unitCost = max(1, (int) ($model->credits_per_unit ?: CreditWalletService::VIDEO_CREDITS_PER_SHOT));

        $preFlight = $this->promptSanitizer->runPreFlightCheck(
            $project,
            $storyboard,
            $targets,
            $isExplicitSelection,
            $model->model_code
        );

        $eligible = $preFlight['eligible'];

        if ($eligible->isEmpty()) {
            if (!empty($preFlight['skipped_up_to_date']) && empty($preFlight['skipped_missing_frame'])) {
                return [
                    'ai_job' => null,
                    'already_up_to_date' => true,
                    'allowed_shots' => 0,
                    'skipped_due_to_credits' => 0,
                    'skipped_missing_frame' => [],
                    'skipped_up_to_date' => $preFlight['skipped_up_to_date'],
                    'reserved_credits' => 0,
                    'warnings' => $preFlight['warnings'],
                ];
            }

            throw new \RuntimeException('Cú máy chưa có khung hình ở Bước 6. Vui lòng tạo hoặc chọn khung hình trước khi tạo video.');
        }

        $allowance = $this->creditWalletService->calculateBatchAllowance($user, $eligible->count(), $unitCost);
        if ($allowance['allowed_shots'] <= 0) {
            throw new QuotaExceededException(
                "Không đủ Điểm tạo video (cần {$unitCost} Điểm/cú máy, hiện còn {$allowance['available_credits']} Điểm). Vui lòng nâng cấp gói hoặc nạp thêm điểm."
            );
        }

        $plannedItems = $eligible->take($allowance['allowed_shots'])->values();
        $plannedShotNumbers = $plannedItems->map(fn (array $item) => (int) $item['shot']->shot_number)->values()->all();
        $reservedCredits = $allowance['required_credits'];

        $aiJob = DB::transaction(function () use (
            $user,
            $project,
            $episode,
            $model,
            $plannedShotNumbers,
            $reservedCredits,
            $unitCost,
            $preFlight,
            $allowance
        ) {
            $aiJob = AiJob::create([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'ai_model_id' => $model->id,
                'job_type' => 'generate_videos',
                'subject_type' => 'episode',
                'subject_id' => $episode->id,
                'status' => 'QUEUED',
                'progress' => 0,
                'payload_json' => [
                    'episode_id' => $episode->id,
                    'shot_numbers' => $plannedShotNumbers,
                    'unit_cost' => $unitCost,
                    'reserved_credits' => $reservedCredits,
                    'skipped_due_to_credits' => $allowance['skipped_shots'],
                    'skipped_missing_frame' => $preFlight['skipped_missing_frame'],
                    'skipped_up_to_date' => $preFlight['skipped_up_to_date'],
                    'warnings' => $preFlight['warnings'],
                ],
            ]);

            $this->creditWalletService->reserveVideoCredits(
                $user,
                $aiJob->id,
                $reservedCredits,
                "reserve_video_job_{$aiJob->id}"
            );

            GenerateShotVideosJob::dispatch($aiJob->id)->afterCommit();

            return $aiJob;
        });

        return [
            'ai_job' => $aiJob,
            'already_up_to_date' => false,
            'allowed_shots' => count($plannedShotNumbers),
            'skipped_due_to_credits' => $allowance['skipped_shots'],
            'skipped_missing_frame' => $preFlight['skipped_missing_frame'],
            'skipped_up_to_date' => $preFlight['skipped_up_to_date'],
            'reserved_credits' => $reservedCredits,
            'warnings' => $preFlight['warnings'],
        ];
    }

    /**
     * Pha 2: Chạy tuần tự từng shot Image-to-Video trong Queue worker; chốt trừ/hoàn điểm theo từng shot.
     */
    public function processGenerateVideosJob(AiJob $aiJob): void
    {
        $aiJob->update([
            'status' => 'RUNNING',
            'started_at' => $aiJob->started_at ?? now(),
            'error_message' => null,
        ]);

        $payload = is_array($aiJob->payload_json) ? $aiJob->payload_json : [];
        $episodeId = (int) ($payload['episode_id'] ?? $aiJob->subject_id);
        $shotNumbers = array_values(array_unique(array_map('intval', $payload['shot_numbers'] ?? [])));
        $unitCost = max(1, (int) ($payload['unit_cost'] ?? CreditWalletService::VIDEO_CREDITS_PER_SHOT));

        $user = User::findOrFail($aiJob->user_id);
        $project = Project::with('context')->findOrFail($aiJob->project_id);
        $episode = Episode::findOrFail($episodeId);
        $reservation = CreditReservation::where('ai_job_id', $aiJob->id)->first();

        try {
            /** @var Storyboard|null $storyboard */
            $storyboard = $episode->storyboard()
                ->with([
                    'shots' => fn ($q) => $q->orderBy('order_index'),
                    'shots.activeImageVariant',
                    'shots.activeAudio',
                ])
                ->first();

            if (!$storyboard || $storyboard->shots->isEmpty()) {
                if ($reservation) {
                    $this->creditWalletService->releaseVideoReservation($reservation);
                }
                $aiJob->update([
                    'status' => 'FAILED',
                    'progress' => 100,
                    'error_message' => 'Tập này chưa có bảng phân cảnh trong hệ thống.',
                    'finished_at' => now(),
                ]);

                return;
            }

            $targets = $storyboard->shots
                ->filter(fn (Shot $s) => in_array((int) $s->shot_number, $shotNumbers, true))
                ->values();

            $modelCode = $aiJob->model?->model_code ?: self::DEFAULT_MODEL_CODE;
            $providerId = $aiJob->model?->provider_id
                ?? AiProvider::firstOrCreate(['provider_name' => 'heygen'], ['is_active' => true])->id;

            $totalTargets = $targets->count();
            $processedCount = 0;
            $generatedVariantIds = [];
            $failedShots = [];
            $creditsCommitted = 0;
            $attemptNumber = (int) ($aiJob->attempts()->max('attempt_number') ?? 0);

            foreach ($targets as $shot) {
                /** @var Shot $shot */
                $existingVariant = ShotVideoVariant::where('ai_job_id', $aiJob->id)
                    ->where('shot_id', $shot->id)
                    ->first();

                if ($existingVariant) {
                    $generatedVariantIds[] = $existingVariant->id;
                    $creditsCommitted += (int) $existingVariant->credits_consumed;
                    $processedCount++;
                    $aiJob->update([
                        'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                    ]);
                    continue;
                }

                if ($shot->active_image_variant_id === null || $shot->activeImageVariant === null) {
                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => 'Cú máy chưa có khung hình neo ở Bước 6.',
                    ];
                    $processedCount++;
                    $aiJob->update([
                        'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                    ]);
                    continue;
                }

                $clipDuration = $this->promptSanitizer->resolveClipDuration((float) $shot->duration_seconds);
                $motionPrompt = $this->promptSanitizer->sanitizeMotionPrompt($project, $shot);
                $clipKey = $this->promptSanitizer->computeClipKey(
                    (int) $shot->active_image_variant_id,
                    $motionPrompt,
                    $clipDuration,
                    $modelCode
                );
                $lipSync = $this->promptSanitizer->shouldUseLipSync($shot);

                $attemptNumber++;
                $startedAtHr = hrtime(true);

                try {
                    $videoResult = $this->heyGenService->generateShotVideo(
                        $shot->activeImageVariant->image_url,
                        $motionPrompt,
                        $clipDuration,
                        $project->aspect_ratio ?: '16:9',
                        $lipSync ? $shot->activeAudio?->audio_url : null,
                        $lipSync
                    );

                    $stored = $this->storeVideoFile(
                        $project,
                        $shot,
                        $videoResult['video_bytes'],
                        $videoResult['extension']
                    );
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);

                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $providerId,
                        'response_code' => '200',
                        'error_message' => null,
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $variant = DB::transaction(function () use (
                        $aiJob,
                        $shot,
                        $stored,
                        $motionPrompt,
                        $clipDuration,
                        $unitCost,
                        $clipKey,
                        $reservation
                    ) {
                        $variant = ShotVideoVariant::create([
                            'shot_id' => $shot->id,
                            'source_image_variant_id' => $shot->active_image_variant_id,
                            'video_url' => $stored['url'],
                            'cloudinary_public_id' => $stored['public_id'],
                            'motion_prompt_used' => $motionPrompt,
                            'duration_seconds' => $clipDuration,
                            'credits_consumed' => $unitCost,
                            'clip_key' => $clipKey,
                            'ai_job_id' => $aiJob->id,
                        ]);

                        $shot->update([
                            'active_video_variant_id' => $variant->id,
                        ]);

                        if ($reservation) {
                            $this->creditWalletService->commitVideoShot(
                                $reservation,
                                $unitCost,
                                "video_commit_{$aiJob->id}_shot_{$shot->id}"
                            );
                        }

                        return $variant;
                    });

                    $creditsCommitted += $unitCost;
                    $generatedVariantIds[] = $variant->id;
                } catch (\Throwable $e) {
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);
                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $providerId,
                        'response_code' => $this->extractErrorCode($e),
                        'error_message' => $e->getMessage(),
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                }

                $processedCount++;
                $aiJob->update([
                    'progress' => min(99, (int) floor(($processedCount / max(1, $totalTargets)) * 100)),
                ]);
            }

            $creditsRefunded = 0;
            if ($reservation) {
                $freshReservation = $reservation->fresh();
                $creditsRefunded = (int) ($freshReservation?->held_amount ?? 0);
                if ($creditsRefunded > 0 || $freshReservation?->status === 'holding') {
                    $this->creditWalletService->releaseVideoReservation($freshReservation);
                }
            }

            $allFailed = empty($generatedVariantIds) && !empty($failedShots);
            $aiJob->update([
                'status' => $allFailed ? 'FAILED' : 'COMPLETED',
                'progress' => 100,
                'error_message' => $allFailed
                    ? ($failedShots[0]['error'] ?? 'Không thể tạo video AI.')
                    : (!empty($failedShots) ? ($failedShots[0]['error'] ?? null) : null),
                'result_json' => [
                    'generated_count' => count($generatedVariantIds),
                    'variant_ids' => $generatedVariantIds,
                    'failed_shots' => $failedShots,
                    'credits_committed' => $creditsCommitted,
                    'credits_refunded' => $creditsRefunded,
                    'skipped_due_to_credits' => (int) ($payload['skipped_due_to_credits'] ?? 0),
                ],
                'finished_at' => now(),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'GENERATE_SHOT_VIDEOS',
                'entity_name' => 'shot_video_variants',
                'entity_id' => (string) $storyboard->id,
                'meta_json' => json_encode([
                    'ai_job_id' => $aiJob->id,
                    'episode_id' => $episode->id,
                    'generated_count' => count($generatedVariantIds),
                    'failed_count' => count($failedShots),
                    'credits_committed' => $creditsCommitted,
                    'credits_refunded' => $creditsRefunded,
                ]),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            if ($reservation) {
                $freshReservation = $reservation->fresh();
                if ($freshReservation && $freshReservation->status === 'holding') {
                    $this->creditWalletService->releaseVideoReservation($freshReservation);
                }
            }

            throw $e;
        }
    }

    /**
     * @return array{url: string, public_id: string}
     */
    private function storeVideoFile(Project $project, Shot $shot, string $bytes, string $extension): array
    {
        if ($this->cloudinaryService->isConfigured()) {
            $tempPath = tempnam(sys_get_temp_dir(), 'vid_');
            if ($tempPath === false) {
                throw new \RuntimeException('Không thể tạo file tạm để tải video lên Cloudinary.');
            }

            $videoPath = $tempPath . '.' . $extension;
            @rename($tempPath, $videoPath);

            try {
                file_put_contents($videoPath, $bytes);

                return $this->cloudinaryService->uploadVideo(
                    $videoPath,
                    "storytoscene/projects/{$project->id}/videos"
                );
            } finally {
                if (file_exists($videoPath)) {
                    @unlink($videoPath);
                }
            }
        }

        $relativePath = sprintf('videos/project-%d/shot-%d-%s.%s', $project->id, $shot->id, Str::random(10), $extension);
        Storage::disk('public')->put($relativePath, $bytes);

        return [
            'url' => url(Storage::url($relativePath)),
            'public_id' => 'local:' . $relativePath,
        ];
    }

    private function resolveVideoModel(): AiModel
    {
        $provider = AiProvider::firstOrCreate(
            ['provider_name' => 'heygen'],
            ['is_active' => true]
        );

        return AiModel::firstOrCreate(
            [
                'provider_id' => $provider->id,
                'model_code' => self::DEFAULT_MODEL_CODE,
            ],
            [
                'display_name' => 'HeyGen Image-to-Video v2',
                'model_type' => 'video',
                'tier' => 'standard',
                'credits_per_unit' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
                'is_active' => true,
            ]
        );
    }

    private function extractErrorCode(\Throwable $e): string
    {
        if (preg_match('/\((\d{3})\)/', $e->getMessage(), $matches)) {
            return $matches[1];
        }

        return '500';
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        if ((int) $project->user_id !== (int) $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        if ((int) $episode->project_id !== (int) $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }
}

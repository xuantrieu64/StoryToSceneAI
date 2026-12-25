<?php

namespace App\Services\Storyboard;

use App\Exceptions\AiServiceUnavailableException;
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
use App\Services\Ai\PricingService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Ai\VideoProviderFactory;
use App\Services\Billing\CreditWalletService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoService
{
    private const DEFAULT_MODEL_CODE = 'json2video-motion';

    public function __construct(
        private VideoProviderFactory $videoProviderFactory,
        private CreditWalletService $creditWalletService,
        private CloudinaryService $cloudinaryService,
        private VideoPromptSanitizer $promptSanitizer,
        private ?ProviderGuardService $providerGuard = null,
        private ?PricingService $pricingService = null,
    ) {}

    /**
     * Liệt kê các model tạo video đang bật cùng trạng thái cấu hình driver.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAvailableVideoModels(): array
    {
        $models = AiModel::with('provider')
            ->where('model_type', 'video')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $models->map(function (AiModel $model): array {
            $configured = false;
            try {
                $configured = ($model->provider?->is_active ?? true)
                    && $this->videoProviderFactory->resolveDriver($model)->isConfigured();
            } catch (\Throwable) {
                $configured = false;
            }

            $config = is_array($model->config_json) ? $model->config_json : [];

            return [
                'id' => (string) $model->id,
                'model_code' => $model->model_code,
                'display_name' => $model->display_name ?: $model->model_code,
                'provider_name' => $model->provider?->provider_name,
                'tier' => $model->tier,
                'credits_per_unit' => (int) $model->credits_per_unit,
                'pricing_unit' => $model->pricing_unit ?: 'per_clip',
                'is_free_test' => $model->isFreeTest(),
                'is_configured' => $configured,
                'supports_lip_sync' => (bool) ($config['supports_lip_sync'] ?? false),
                'exact_duration' => (bool) ($config['exact_duration'] ?? false),
                'supported_durations' => $config['supported_durations'] ?? null,
                'min_duration_seconds' => (int) ($config['min_duration_seconds'] ?? 2),
                'max_duration_seconds' => (int) ($config['max_duration_seconds'] ?? 15),
                'description' => (string) ($config['description'] ?? ''),
            ];
        })->values()->all();
    }

    /**
     * Pha 1: Pre-Flight Gate, tính hạn mức theo từng model, đặt cọc Điểm tạo video (nếu > 0) và đẩy Job vào Queue.
     *
     * @param  array<int, int>  $shotNumbers
     * @param  array<int|string, string>  $shotModels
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
        array $shotNumbers = [],
        ?string $modelCode = null,
        array $shotModels = []
    ): array {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.activeImageVariant',
                'shots.assets.approvedImage',
                'shots.activeAudio',
                'shots.activeVideoVariant',
            ])
            ->first();

        if (! $storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng lập bảng phân cảnh trước khi tạo video.');
        }

        $normalizedShotNumbers = array_values(array_unique(array_map('intval', $shotNumbers)));
        $isExplicitSelection = ! empty($normalizedShotNumbers);

        $targets = $isExplicitSelection
            ? $storyboard->shots->filter(fn (Shot $s) => in_array((int) $s->shot_number, $normalizedShotNumbers, true))->values()
            : $storyboard->shots->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy phù hợp trong bảng phân cảnh của tập này.');
        }

        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $guard->ensureSystemEnabled();

        return Cache::lock("dispatch:generate_videos:ep:{$episode->id}", 10)->block(5, function () use (
            $user,
            $project,
            $episode,
            $storyboard,
            $targets,
            $isExplicitSelection,
            $modelCode,
            $shotModels,
            $guard
        ) {
            $activeJobs = AiJob::query()
                ->where('project_id', $project->id)
                ->where('job_type', 'generate_videos')
                ->where('subject_type', 'episode')
                ->where('subject_id', $episode->id)
                ->whereIn('status', ['QUEUED', 'RUNNING'])
                ->latest('created_at')
                ->get();

            $coveredShotNumbers = [];
            $coveringJob = null;
            foreach ($activeJobs as $job) {
                $jobShots = array_map('intval', (array) ($job->payload_json['shot_numbers'] ?? []));
                if (empty($jobShots)) {
                    return [
                        'ai_job' => $job,
                        'already_up_to_date' => false,
                        'allowed_shots' => count($job->payload_json['shot_numbers'] ?? []),
                        'skipped_due_to_credits' => 0,
                        'skipped_missing_frame' => [],
                        'skipped_up_to_date' => [],
                        'reserved_credits' => (int) ($job->payload_json['reserved_credits'] ?? 0),
                        'warnings' => [],
                    ];
                }
                $coveredShotNumbers = array_merge($coveredShotNumbers, $jobShots);
                $coveringJob ??= $job;
            }
            $coveredShotNumbers = array_values(array_unique($coveredShotNumbers));

            $uncoveredTargets = $targets->filter(
                fn (Shot $s) => ! in_array((int) $s->shot_number, $coveredShotNumbers, true)
            )->values();

            if ($uncoveredTargets->isEmpty() && $coveringJob !== null) {
                return [
                    'ai_job' => $coveringJob,
                    'already_up_to_date' => false,
                    'allowed_shots' => count($coveringJob->payload_json['shot_numbers'] ?? []),
                    'skipped_due_to_credits' => 0,
                    'skipped_missing_frame' => [],
                    'skipped_up_to_date' => [],
                    'reserved_credits' => (int) ($coveringJob->payload_json['reserved_credits'] ?? 0),
                    'warnings' => [],
                ];
            }

            $project->loadMissing('context');
            $defaultModel = $this->resolveVideoModel($modelCode);
            $resolvedShotModels = $this->resolvePerShotModels($uncoveredTargets, $defaultModel, $shotModels);

            foreach ($resolvedShotModels as $shotModel) {
                $guard->ensureCanRunModel($shotModel);
            }

            // Chốt chặn nhanh (trước khi gọi Gemini dịch prompt) để báo lỗi hết Điểm ngay (< 50ms)
            // và không lãng phí lượt gọi API dịch khi người dùng chưa đủ tổng Điểm sáng tạo.
            $framedTargets = $uncoveredTargets->filter(
                fn (Shot $s) => $s->active_image_variant_id !== null && $s->activeImageVariant !== null
            )->values();

            if ($framedTargets->isNotEmpty()) {
                $guaranteedTotalCost = 0;
                $guaranteedShotCount = 0;

                foreach ($framedTargets as $shot) {
                    /** @var Shot $shot */
                    $shotNum = (int) $shot->shot_number;
                    $model = $resolvedShotModels[$shotNum];

                    $definitelyNeedsGeneration = $isExplicitSelection
                        || $shot->activeVideoVariant === null
                        || (int) $shot->activeVideoVariant->source_image_variant_id !== (int) $shot->active_image_variant_id
                        || (int) $shot->activeVideoVariant->ai_model_id !== (int) $model->id;

                    if (! $definitelyNeedsGeneration) {
                        continue;
                    }

                    $effectiveSeconds = $this->promptSanitizer->resolveEffectiveShotSeconds($shot);
                    $clipDuration = $this->promptSanitizer->resolveClipDuration($effectiveSeconds, $model);
                    $lipSync = $this->promptSanitizer->shouldUseLipSync($shot, $model);
                    $guaranteedTotalCost += $this->creditWalletService->calculateModelShotCost(
                        $model,
                        (float) $clipDuration,
                        $lipSync
                    );
                    $guaranteedShotCount++;
                }

                if ($guaranteedTotalCost > 0) {
                    $availableCredits = $this->creditWalletService->getOrCreateWallet($user)->availableCredits();
                    if ($availableCredits < $guaranteedTotalCost) {
                        $missingCredits = $guaranteedTotalCost - $availableCredits;
                        $shotLabel = $guaranteedShotCount === 1 ? 'cú máy này' : "{$guaranteedShotCount} cú máy";

                        throw new QuotaExceededException(
                            "Không đủ Điểm sáng tạo để tạo {$shotLabel} (cần tổng {$guaranteedTotalCost} Điểm, hiện còn {$availableCredits} Điểm khả dụng, thiếu {$missingCredits} Điểm). Vui lòng nạp thêm Điểm sáng tạo hoặc nâng cấp gói."
                        );
                    }
                }
            }

            $preFlight = $this->runPerShotPreFlight(
                $project,
                $storyboard,
                $uncoveredTargets,
                $isExplicitSelection,
                $resolvedShotModels
            );

            $eligible = $preFlight['eligible'];

            if ($eligible->isEmpty()) {
                if (! empty($preFlight['skipped_up_to_date']) && empty($preFlight['skipped_missing_frame'])) {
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

            // Kiểm tra đủ 100% tổng chi phí của cả lô (All-or-Nothing) sau khi đã lọc dedup clip_key.
            $totalRequiredCredits = (int) $eligible->sum(fn (array $item) => max(0, (int) $item['cost']));
            $availableCredits = $this->creditWalletService->getOrCreateWallet($user)->availableCredits();

            if ($totalRequiredCredits > 0 && $availableCredits < $totalRequiredCredits) {
                $eligibleCount = $eligible->count();
                $missingCredits = $totalRequiredCredits - $availableCredits;
                $shotLabel = $eligibleCount === 1 ? 'cú máy này' : "{$eligibleCount} cú máy";

                throw new QuotaExceededException(
                    "Không đủ Điểm sáng tạo để tạo {$shotLabel} (cần tổng {$totalRequiredCredits} Điểm, hiện còn {$availableCredits} Điểm khả dụng, thiếu {$missingCredits} Điểm). Vui lòng nạp thêm Điểm sáng tạo hoặc nâng cấp gói."
                );
            }

            $plannedItems = $eligible->values();
            $plannedShotNumbers = $plannedItems->map(fn (array $item) => (int) $item['shot']->shot_number)->values()->all();
            $shotPlans = [];
            foreach ($plannedItems as $item) {
                $shotNum = (int) $item['shot']->shot_number;
                $shotPlans[$shotNum] = [
                    'model_id' => (int) $item['model']->id,
                    'model_code' => $item['model']->model_code,
                    'cost' => (int) $item['cost'],
                ];
            }

            $reservedCredits = $totalRequiredCredits;

            $aiJob = DB::transaction(function () use (
                $user,
                $project,
                $episode,
                $defaultModel,
                $plannedShotNumbers,
                $shotPlans,
                $reservedCredits,
                $preFlight
            ) {
                $aiJob = AiJob::create([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'ai_model_id' => $defaultModel->id,
                    'job_type' => 'generate_videos',
                    'subject_type' => 'episode',
                    'subject_id' => $episode->id,
                    'status' => 'QUEUED',
                    'progress' => 0,
                    'payload_json' => [
                        'episode_id' => $episode->id,
                        'shot_numbers' => $plannedShotNumbers,
                        'shot_plans' => $shotPlans,
                        'unit_cost' => (int) $defaultModel->credits_per_unit,
                        'reserved_credits' => $reservedCredits,
                        'skipped_due_to_credits' => 0,
                        'skipped_missing_frame' => $preFlight['skipped_missing_frame'],
                        'skipped_up_to_date' => $preFlight['skipped_up_to_date'],
                        'warnings' => $preFlight['warnings'],
                    ],
                ]);

                if ($reservedCredits > 0) {
                    $this->creditWalletService->reserveVideoCredits(
                        $user,
                        $aiJob->id,
                        $reservedCredits,
                        "reserve_video_job_{$aiJob->id}"
                    );
                }

                GenerateShotVideosJob::dispatch($aiJob->id)->afterCommit();

                return $aiJob;
            });

            return [
                'ai_job' => $aiJob,
                'already_up_to_date' => false,
                'allowed_shots' => count($plannedShotNumbers),
                'skipped_due_to_credits' => 0,
                'skipped_missing_frame' => $preFlight['skipped_missing_frame'],
                'skipped_up_to_date' => $preFlight['skipped_up_to_date'],
                'reserved_credits' => $reservedCredits,
                'warnings' => $preFlight['warnings'],
            ];
        });
    }

    /**
     * Chọn lại 1 biến thể video đã tạo làm clip chính thức của cú máy.
     */
    public function selectVariant(
        User $user,
        Project $project,
        Episode $episode,
        int $shotNumber,
        int $variantId
    ): Storyboard {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()->first();
        if (! $storyboard) {
            throw ValidationException::withMessages([
                'storyboard' => ['Tập này chưa có bảng phân cảnh.'],
            ]);
        }

        /** @var Shot|null $shot */
        $shot = $storyboard->shots()->where('shot_number', $shotNumber)->first();
        if (! $shot) {
            throw ValidationException::withMessages([
                'shot' => ["Không tìm thấy cú máy số {$shotNumber}."],
            ]);
        }

        $variant = ShotVideoVariant::where('shot_id', $shot->id)->where('id', $variantId)->first();
        if (! $variant) {
            throw ValidationException::withMessages([
                'variant_id' => ['Biến thể video không thuộc cú máy này.'],
            ]);
        }

        $shot->update([
            'active_video_variant_id' => $variant->id,
        ]);

        return $storyboard->fresh([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets.approvedImage',
            'shots.activeImageVariant',
            'shots.activeVideoVariant.aiModel.provider',
            'shots.videoVariants.aiModel.provider',
            'shots.activeAudio.voice',
        ]);
    }

    /**
     * Pha 2: Chạy tuần tự từng shot qua driver tương ứng trong Queue worker; chốt trừ/hoàn điểm theo từng shot.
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
        $shotPlans = is_array($payload['shot_plans'] ?? null) ? $payload['shot_plans'] : [];
        $fallbackUnitCost = max(0, (int) ($payload['unit_cost'] ?? CreditWalletService::VIDEO_CREDITS_PER_SHOT));

        $user = User::findOrFail($aiJob->user_id);
        $project = Project::with('context')->findOrFail($aiJob->project_id);
        $episode = Episode::findOrFail($episodeId);
        $reservation = CreditReservation::where('ai_job_id', $aiJob->id)->first();
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);

        try {
            /** @var Storyboard|null $storyboard */
            $storyboard = $episode->storyboard()
                ->with([
                    'shots' => fn ($q) => $q->orderBy('order_index'),
                    'shots.activeImageVariant',
                    'shots.assets.approvedImage',
                    'shots.activeAudio',
                ])
                ->first();

            if (! $storyboard || $storyboard->shots->isEmpty()) {
                if ($reservation && $reservation->status === 'holding') {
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

            $defaultModel = $aiJob->model ?? $this->resolveVideoModel(null);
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

                $plan = $shotPlans[(string) $shot->shot_number] ?? $shotPlans[(int) $shot->shot_number] ?? null;
                $shotModel = is_array($plan) && ! empty($plan['model_id'])
                    ? (AiModel::with('provider')->find((int) $plan['model_id']) ?? $defaultModel)
                    : $defaultModel;
                $shotCost = is_array($plan) && array_key_exists('cost', $plan)
                    ? max(0, (int) $plan['cost'])
                    : ($shotModel->isFreeTest() ? 0 : $fallbackUnitCost);

                $providerId = $shotModel->provider_id
                    ?? AiProvider::firstOrCreate(['provider_name' => 'json2video'], ['is_active' => true])->id;

                $effectiveSeconds = $this->promptSanitizer->resolveEffectiveShotSeconds($shot);
                $clipDuration = $this->promptSanitizer->resolveClipDuration($effectiveSeconds, $shotModel);
                $motionPrompt = $this->promptSanitizer->sanitizeMotionPrompt($project, $shot);
                $lipSync = $this->promptSanitizer->shouldUseLipSync($shot, $shotModel);
                $references = $this->promptSanitizer->resolveShotCharacterReferences($shot);
                $referenceSignature = $this->promptSanitizer->buildReferenceSignature($references);
                $clipKey = $this->promptSanitizer->computeClipKey(
                    (int) $shot->active_image_variant_id,
                    $motionPrompt,
                    $clipDuration,
                    $shotModel->model_code,
                    $lipSync ? $shot->active_audio_id : null,
                    $referenceSignature
                );

                $attemptNumber++;
                $startedAtHr = hrtime(true);

                try {
                    $guard->ensureCanRunModel($shotModel);

                    $shotBreakdown = $pricing->estimateBreakdown($shotModel, $clipDuration, $lipSync);
                    $shotProviderCostVnd = (float) $shotBreakdown['provider_cost_vnd'];

                    if ($shotCost > 0) {
                        $remainingPreferredCost = $shotCost;
                        foreach ($targets->slice($processedCount + 1) as $remShot) {
                            $remPlan = $shotPlans[(string) $remShot->shot_number] ?? $shotPlans[(int) $remShot->shot_number] ?? null;
                            $remainingPreferredCost += is_array($remPlan) && array_key_exists('cost', $remPlan)
                                ? max(0, (int) $remPlan['cost'])
                                : $shotCost;
                        }
                        $reservation = $this->creditWalletService->ensureActiveHoldingReservation(
                            $user,
                            $aiJob,
                            $reservation,
                            $shotCost,
                            $remainingPreferredCost,
                            "shot_{$shot->id}_att_{$attemptNumber}"
                        );
                    }

                    $driver = $this->videoProviderFactory->resolveDriver($shotModel);
                    $driverReferences = array_map(
                        static fn (array $r): array => ['url' => $r['url'], 'label' => $r['label']],
                        $references
                    );
                    $videoResult = $driver->generateShotVideo(
                        $shot->activeImageVariant->image_url,
                        $motionPrompt,
                        $clipDuration,
                        $project->aspect_ratio ?: '16:9',
                        $lipSync ? $shot->activeAudio?->audio_url : null,
                        $lipSync,
                        $shot->camera_movement,
                        $driverReferences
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

                    try {
                        $variant = DB::transaction(function () use (
                            $aiJob,
                            $user,
                            $project,
                            $shot,
                            $shotModel,
                            $providerId,
                            $stored,
                            $motionPrompt,
                            $clipDuration,
                            $videoResult,
                            $shotCost,
                            $shotProviderCostVnd,
                            $clipKey,
                            $reservation,
                            $guard
                        ) {
                            if ($reservation && $shotCost > 0) {
                                $this->creditWalletService->commitVideoShot(
                                    $reservation,
                                    $shotCost,
                                    "video_commit_{$aiJob->id}_shot_{$shot->id}",
                                    $shotProviderCostVnd
                                );
                            }

                            $variant = ShotVideoVariant::create([
                                'shot_id' => $shot->id,
                                'source_image_variant_id' => $shot->active_image_variant_id,
                                'ai_model_id' => $shotModel->id,
                                'video_url' => $stored['url'],
                                'cloudinary_public_id' => $stored['public_id'],
                                'motion_prompt_used' => $motionPrompt,
                                'duration_seconds' => (float) ($videoResult['duration_seconds'] ?? $clipDuration),
                                'credits_consumed' => $shotCost,
                                'clip_key' => $clipKey,
                                'ai_job_id' => $aiJob->id,
                            ]);

                            $shot->update([
                                'active_video_variant_id' => $variant->id,
                            ]);

                            $guard->recordUsageSuccess([
                                'user_id' => $user->id,
                                'project_id' => $project->id,
                                'provider_id' => $providerId,
                                'model_id' => $shotModel->id,
                                'ai_job_id' => $aiJob->id,
                                'task_type' => AiModel::TASK_VIDEO,
                                'credits_charged' => $shotCost,
                                'provider_cost_vnd' => $shotProviderCostVnd,
                            ]);

                            return $variant;
                        });
                    } catch (\Throwable $persistError) {
                        $this->cleanupStoredVideo($stored['public_id'] ?? null);
                        throw $persistError;
                    }

                    $creditsCommitted += $shotCost;
                    $generatedVariantIds[] = $variant->id;
                } catch (AiServiceUnavailableException $e) {
                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                    break;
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

                    $guard->recordUsageFailure([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'provider_id' => $providerId,
                        'model_id' => $shotModel->id,
                        'ai_job_id' => $aiJob->id,
                        'task_type' => AiModel::TASK_VIDEO,
                        'error_message' => $e->getMessage(),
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

            $allFailed = empty($generatedVariantIds) && ! empty($failedShots);
            $aiJob->update([
                'status' => $allFailed ? 'FAILED' : 'COMPLETED',
                'progress' => 100,
                'error_message' => $allFailed
                    ? ($failedShots[0]['error'] ?? 'Không thể tạo video AI.')
                    : (! empty($failedShots) ? ($failedShots[0]['error'] ?? null) : null),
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
     * @param  Collection<int, Shot>  $targets
     * @param  array<int|string, string>  $shotModels
     * @return array<int, AiModel>
     */
    private function resolvePerShotModels(Collection $targets, AiModel $defaultModel, array $shotModels): array
    {
        $map = [];
        $cacheByCode = [$defaultModel->model_code => $defaultModel];

        foreach ($targets as $shot) {
            $shotNum = (int) $shot->shot_number;
            $requestedCode = $shotModels[(string) $shotNum] ?? $shotModels[$shotNum] ?? null;
            if (is_string($requestedCode) && trim($requestedCode) !== '') {
                $code = trim($requestedCode);
                if (! isset($cacheByCode[$code])) {
                    $cacheByCode[$code] = $this->resolveVideoModel($code);
                }
                $model = $cacheByCode[$code];
            } else {
                $model = $defaultModel;
            }

            $driver = $this->videoProviderFactory->resolveDriver($model);
            if (! $driver->isConfigured()) {
                $providerLabel = $model->provider?->provider_name ?: $model->model_code;
                throw new \RuntimeException("Model '{$model->display_name}' ({$providerLabel}) chưa được cấu hình API Key trên máy chủ.");
            }

            $map[$shotNum] = $model;
        }

        return $map;
    }

    /**
     * @param  Collection<int, Shot>  $targets
     * @param  array<int, AiModel>  $shotModelMap
     * @return array{
     *   eligible: Collection<int, array{shot: Shot, model: AiModel, motion_prompt: string, duration_seconds: int, clip_key: string, lip_sync: bool, cost: int}>,
     *   skipped_missing_frame: array<int, int>,
     *   skipped_up_to_date: array<int, int>,
     *   warnings: array<int, string>
     * }
     */
    private function runPerShotPreFlight(
        Project $project,
        Storyboard $storyboard,
        Collection $targets,
        bool $isExplicitSelection,
        array $shotModelMap
    ): array {
        $eligible = collect();
        $skippedMissingFrame = [];
        $skippedUpToDate = [];
        $warnings = [];

        foreach ($targets as $shot) {
            /** @var Shot $shot */
            $shotNum = (int) $shot->shot_number;
            $model = $shotModelMap[$shotNum];

            $check = $this->promptSanitizer->runPreFlightCheck(
                $project,
                $storyboard,
                collect([$shot]),
                $isExplicitSelection,
                $model->model_code,
                $model
            );

            $skippedMissingFrame = array_merge($skippedMissingFrame, $check['skipped_missing_frame']);
            $skippedUpToDate = array_merge($skippedUpToDate, $check['skipped_up_to_date']);
            $warnings = array_merge($warnings, $check['warnings']);

            foreach ($check['eligible'] as $item) {
                $cost = $this->creditWalletService->calculateModelShotCost(
                    $model,
                    (float) $item['duration_seconds'],
                    (bool) $item['lip_sync']
                );
                $item['model'] = $model;
                $item['cost'] = $cost;
                $eligible->push($item);
            }
        }

        return [
            'eligible' => $eligible,
            'skipped_missing_frame' => array_values(array_unique($skippedMissingFrame)),
            'skipped_up_to_date' => array_values(array_unique($skippedUpToDate)),
            'warnings' => array_values(array_unique($warnings)),
        ];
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

            $videoPath = $tempPath.'.'.$extension;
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

        return $this->cloudinaryService->storePublicBytes($relativePath, $bytes, 'local:');
    }

    private function cleanupStoredVideo(?string $publicId): void
    {
        if (! is_string($publicId) || trim($publicId) === '') {
            return;
        }

        try {
            if (str_starts_with($publicId, 'local:')) {
                Storage::disk('public')->delete(substr($publicId, strlen('local:')));
            } else {
                $this->cloudinaryService->deleteAudio($publicId);
            }
        } catch (\Throwable) {
            // Bỏ qua lỗi dọn file mồ côi
        }
    }

    private function resolveVideoModel(?string $requestedCode): AiModel
    {
        $code = is_string($requestedCode) && trim($requestedCode) !== '' ? trim($requestedCode) : null;

        if ($code !== null) {
            $existing = AiModel::with('provider')
                ->where('model_code', $code)
                ->where('model_type', 'video')
                ->first();

            if ($existing) {
                if (! $existing->is_active || ($existing->provider && ! $existing->provider->is_active)) {
                    throw new \RuntimeException("Model video '{$code}' đã bị vô hiệu hóa bởi quản trị viên.");
                }

                return $existing;
            }

            if (! in_array($code, ['heygen-v2', self::DEFAULT_MODEL_CODE, 'wan-2.1-i2v-free', 'kie-gemini-omni-1-2'], true)) {
                throw new \RuntimeException("Model video '{$code}' không tồn tại hoặc đang bị vô hiệu hóa.");
            }
        }

        $allActive = AiModel::with('provider')
            ->where('model_type', 'video')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (AiModel $m) => $m->provider === null || (bool) $m->provider->is_active)
            ->values();

        if ($code === null && $allActive->isNotEmpty()) {
            foreach ($allActive as $candidate) {
                try {
                    if ($this->videoProviderFactory->resolveDriver($candidate)->isConfigured()) {
                        return $candidate;
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            return $allActive->first();
        }

        $firstActive = $allActive->first();

        if ($firstActive && $code === null) {
            return $firstActive;
        }

        $targetCode = $code ?? self::DEFAULT_MODEL_CODE;
        if ($targetCode === 'heygen-v2') {
            $provider = AiProvider::firstOrCreate(['provider_name' => 'heygen'], ['is_active' => true]);

            return AiModel::firstOrCreate(
                ['provider_id' => $provider->id, 'model_code' => 'heygen-v2'],
                [
                    'display_name' => 'HeyGen',
                    'model_type' => 'video',
                    'tier' => 'premium',
                    'credits_per_unit' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
                    'pricing_unit' => 'per_5s',
                    'config_json' => ['driver' => 'heygen', 'supports_lip_sync' => true, 'supported_durations' => [5, 10, 15]],
                    'is_active' => true,
                    'sort_order' => 3,
                ]
            );
        }

        if ($targetCode === 'kie-gemini-omni-1-2') {
            $provider = AiProvider::firstOrCreate(['provider_name' => 'kie'], ['is_active' => true]);

            return AiModel::firstOrCreate(
                ['provider_id' => $provider->id, 'model_code' => 'kie-gemini-omni-1-2'],
                [
                    'display_name' => 'Gemini Omni 1.2 Flash',
                    'model_type' => 'video',
                    'tier' => 'economy',
                    'credits_per_unit' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
                    'pricing_unit' => 'per_5s',
                    'config_json' => [
                        'is_free_test' => false,
                        'driver' => 'kie_omni',
                        'supports_lip_sync' => false,
                        'exact_duration' => true,
                        'min_duration_seconds' => 3,
                        'max_duration_seconds' => 15,
                    ],
                    'is_active' => true,
                    'sort_order' => 3,
                ]
            );
        }

        if ($targetCode === 'wan-2.1-i2v-free') {
            $provider = AiProvider::firstOrCreate(['provider_name' => 'huggingface'], ['is_active' => true]);

            return AiModel::firstOrCreate(
                ['provider_id' => $provider->id, 'model_code' => 'wan-2.1-i2v-free'],
                [
                    'display_name' => 'Wan 2.1 I2V',
                    'model_type' => 'video',
                    'tier' => 'standard',
                    'credits_per_unit' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
                    'pricing_unit' => 'per_5s',
                    'config_json' => ['is_free_test' => false, 'driver' => 'huggingface_wan', 'supported_durations' => [5], 'max_duration_seconds' => 5],
                    'is_active' => true,
                    'sort_order' => 2,
                ]
            );
        }

        $provider = AiProvider::firstOrCreate(['provider_name' => 'json2video'], ['is_active' => true]);

        return AiModel::firstOrCreate(
            ['provider_id' => $provider->id, 'model_code' => self::DEFAULT_MODEL_CODE],
            [
                'display_name' => 'JSON2Video Economy',
                'model_type' => 'video',
                'tier' => 'economy',
                'credits_per_unit' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
                'pricing_unit' => 'per_5s',
                'config_json' => ['is_free_test' => false, 'driver' => 'json2video_motion', 'exact_duration' => true, 'max_duration_seconds' => 60],
                'is_active' => true,
                'sort_order' => 1,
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

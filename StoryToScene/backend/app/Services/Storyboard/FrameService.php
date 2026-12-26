<?php

namespace App\Services\Storyboard;

use App\Exceptions\AiServiceUnavailableException;
use App\Exceptions\QuotaExceededException;
use App\Jobs\GenerateShotFramesJob;
use App\Models\AiJob;
use App\Models\AiJobAttempt;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditReservation;
use App\Models\Episode;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Shot;
use App\Models\ShotImageVariant;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\CloudflareImageService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\KieService;
use App\Services\Ai\PricingService;
use App\Services\Ai\PromptTemplateService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Billing\CreditWalletService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FrameService
{
    private const DEFAULT_MODEL_CODE = '@cf/black-forest-labs/flux-1-schnell';

    public function __construct(
        private CloudflareImageService $cloudflareImageService,
        private GeminiService $geminiService,
        private AiQuotaService $aiQuotaService,
        private CloudinaryService $cloudinaryService,
        private ?PromptTemplateService $promptTemplateService = null,
        private ?KieService $kieService = null,
        private ?ProviderGuardService $providerGuard = null,
        private ?PricingService $pricingService = null,
        private ?CreditWalletService $creditWalletService = null,
    ) {}

    /**
     * Pha 1: Kiểm tra quyền, tính hợp lệ, chống bấm trùng, kiểm tra quota và đẩy Job tạo khung hình vào hàng đợi.
     */
    public function dispatchGenerateFrames(
        User $user,
        Project $project,
        Episode $episode,
        array $shotNumbers,
        string $tier
    ): AiJob {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
            ])
            ->first();

        if (! $storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng bấm “Lập bảng phân cảnh” trước khi tạo ảnh.');
        }

        $normalizedShotNumbers = array_values(array_unique(array_map('intval', $shotNumbers)));

        $targets = empty($normalizedShotNumbers)
            ? $storyboard->shots->filter(fn (Shot $s) => $s->active_image_variant_id === null)->values()
            : $storyboard->shots->filter(fn (Shot $s) => in_array((int) $s->shot_number, $normalizedShotNumbers, true))->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy phù hợp trong bảng phân cảnh của tập này. Vui lòng tải lại trang hoặc lập lại bảng phân cảnh.');
        }

        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);
        $walletService = $this->creditWalletService ?? app(CreditWalletService::class);

        $guard->ensureSystemEnabled();

        return Cache::lock("dispatch:generate_frames:ep:{$episode->id}", 10)->block(5, function () use ($user, $project, $episode, $targets, $tier, $guard, $pricing, $walletService) {
            $activeJobs = AiJob::query()
                ->where('project_id', $project->id)
                ->where('job_type', 'generate_frames')
                ->where('subject_type', 'episode')
                ->where('subject_id', $episode->id)
                ->whereIn('status', ['QUEUED', 'RUNNING'])
                ->latest('created_at')
                ->get();

            $coveredShotNumbers = [];
            $coveringJob = null;
            foreach ($activeJobs as $job) {
                if ((string) ($job->payload_json['tier'] ?? 'standard') !== $tier) {
                    continue;
                }
                $jobShots = array_map('intval', (array) ($job->payload_json['shot_numbers'] ?? []));
                if (empty($jobShots)) {
                    return $job;
                }
                $coveredShotNumbers = array_merge($coveredShotNumbers, $jobShots);
                $coveringJob ??= $job;
            }
            $coveredShotNumbers = array_values(array_unique($coveredShotNumbers));

            $uncoveredTargets = $targets->filter(
                fn (Shot $s) => ! in_array((int) $s->shot_number, $coveredShotNumbers, true)
            )->values();

            if ($uncoveredTargets->isEmpty() && $coveringJob !== null) {
                return $coveringJob;
            }

            $model = $this->resolveActiveImageModel($tier);
            $guard->ensureCanRunModel($model);
            $this->aiQuotaService->ensureCanGenerateImage($user, $tier);

            $unitCredits = $pricing->estimateCredits($model, 1);
            $reservedCredits = 0;
            if ($unitCredits > 0) {
                $allowance = $walletService->calculateBatchAllowance($user, $uncoveredTargets->count(), $unitCredits);
                if ($allowance['allowed_shots'] <= 0) {
                    throw new QuotaExceededException(
                        "Không đủ Điểm sáng tạo để tạo khung hình (cần {$unitCredits} Điểm/khung hình, hiện còn {$allowance['available_credits']} Điểm). Vui lòng nâng cấp gói hoặc nạp thêm Credit."
                    );
                }
                $uncoveredTargets = $uncoveredTargets->take($allowance['allowed_shots'])->values();
                $reservedCredits = (int) $allowance['required_credits'];
            }

            $targetShotNumbers = $uncoveredTargets->pluck('shot_number')->map(fn ($n) => (int) $n)->values()->all();

            return DB::transaction(function () use ($user, $project, $episode, $model, $targetShotNumbers, $tier, $reservedCredits, $walletService) {
                $aiJob = AiJob::create([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'ai_model_id' => $model->id,
                    'job_type' => 'generate_frames',
                    'subject_type' => 'episode',
                    'subject_id' => $episode->id,
                    'status' => 'QUEUED',
                    'progress' => 0,
                    'payload_json' => [
                        'episode_id' => $episode->id,
                        'shot_numbers' => $targetShotNumbers,
                        'tier' => $tier,
                        'reserved_credits' => $reservedCredits,
                    ],
                ]);

                if ($reservedCredits > 0) {
                    $walletService->reserveCredits(
                        $user,
                        $aiJob->id,
                        $reservedCredits,
                        AiModel::TASK_FRAME,
                        "reserve_frame_job_{$aiJob->id}"
                    );
                }

                GenerateShotFramesJob::dispatch($aiJob->id)->afterCommit();

                return $aiJob;
            });
        });
    }

    /**
     * Pha 2: Thực thi tuần tự từng cú máy trong Laravel Queue worker, ghi log attempt, cập nhật tiến độ và lưu DB.
     */
    public function processGenerateFramesJob(AiJob $aiJob): void
    {
        $aiJob->update([
            'status' => 'RUNNING',
            'started_at' => $aiJob->started_at ?? now(),
            'error_message' => null,
        ]);

        $payload = is_array($aiJob->payload_json) ? $aiJob->payload_json : [];
        $episodeId = (int) ($payload['episode_id'] ?? $aiJob->subject_id);
        $shotNumbers = array_values(array_unique(array_map('intval', $payload['shot_numbers'] ?? [])));
        $tier = (string) ($payload['tier'] ?? 'standard');

        $user = User::findOrFail($aiJob->user_id);
        $project = Project::with(['visualStyle', 'context'])->findOrFail($aiJob->project_id);
        $episode = Episode::findOrFail($episodeId);
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);
        $walletService = $this->creditWalletService ?? app(CreditWalletService::class);
        $reservation = CreditReservation::where('ai_job_id', $aiJob->id)->first();

        try {
            /** @var Storyboard|null $storyboard */
            $storyboard = $episode->storyboard()
                ->with([
                    'shots' => fn ($q) => $q->orderBy('order_index'),
                    'shots.scene',
                    'shots.storyboard',
                    'shots.assets.approvedImage',
                    'shots.activeImageVariant',
                ])
                ->first();

            if (! $storyboard || $storyboard->shots->isEmpty()) {
                if ($reservation && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_FRAME);
                }
                $aiJob->update([
                    'status' => 'FAILED',
                    'progress' => 100,
                    'error_message' => 'Tập này chưa có bảng phân cảnh trong hệ thống.',
                    'finished_at' => now(),
                ]);

                return;
            }

            $targets = empty($shotNumbers)
                ? $storyboard->shots->filter(fn (Shot $s) => $s->active_image_variant_id === null)->values()
                : $storyboard->shots->filter(fn (Shot $s) => in_array((int) $s->shot_number, $shotNumbers, true))->values();

            if ($targets->isEmpty()) {
                if ($reservation && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_FRAME);
                }
                $aiJob->update([
                    'status' => 'COMPLETED',
                    'progress' => 100,
                    'result_json' => [
                        'generated_count' => 0,
                        'variant_ids' => [],
                        'failed_shots' => [],
                        'skipped_due_to_quota' => 0,
                        'tier' => $tier,
                    ],
                    'finished_at' => now(),
                ]);

                return;
            }

            $frameModel = $aiJob->model ?? $this->resolveActiveImageModel($tier);
            $quotaInfo = $this->aiQuotaService->ensureCanGenerateImage($user, $tier);
            $allowedCount = min($targets->count(), $quotaInfo['remaining']);
            $targetsToRun = $targets->take($allowedCount);
            $skippedDueToQuota = max(0, $targets->count() - $targetsToRun->count());

            $imageProvider = strtolower(trim((string) config('services.image.provider', 'cloudflare')));
            $kie = $this->kieService ?? app(KieService::class);
            $modelDriver = strtolower(trim((string) ($frameModel->driver_key ?: $frameModel->provider?->provider_name ?: '')));
            $useKie = ($modelDriver === 'kie' || ($modelDriver === '' && $imageProvider === 'kie')) && $kie->isConfigured();
            $useGeminiMultimodal = ! $useKie && ($modelDriver === 'gemini' || ($modelDriver === '' && in_array($imageProvider, ['gemini', 'auto'], true))) && $this->geminiService->isConfigured();
            $kieProvider = $useKie
                ? AiProvider::firstOrCreate(['provider_name' => 'kie'], ['is_active' => true])
                : null;
            $geminiProvider = $useGeminiMultimodal
                ? AiProvider::firstOrCreate(['provider_name' => 'gemini'], ['is_active' => true])
                : null;
            $cloudflareProvider = AiProvider::firstOrCreate(['provider_name' => 'cloudflare'], ['is_active' => true]);
            $providerId = $kieProvider?->id ?? $geminiProvider?->id ?? $frameModel->provider_id ?? $cloudflareProvider->id;

            $breakdown = $pricing->estimateBreakdown($frameModel, 1);
            $shotCredits = (int) $breakdown['credits'];
            $shotProviderCostVnd = (float) $breakdown['provider_cost_vnd'];

            $totalToRun = $targetsToRun->count();
            $processedCount = 0;
            $generatedVariantIds = [];
            $failedShots = [];
            $creditsCommitted = 0;
            $attemptNumber = (int) ($aiJob->attempts()->max('attempt_number') ?? 0);

            foreach ($targetsToRun as $shot) {
                /** @var Shot $shot */
                $existingVariant = ShotImageVariant::where('ai_job_id', $aiJob->id)
                    ->where('shot_id', $shot->id)
                    ->first();

                if ($existingVariant) {
                    $generatedVariantIds[] = $existingVariant->id;
                    $processedCount++;
                    $aiJob->update([
                        'progress' => min(99, (int) floor(($processedCount / max(1, $totalToRun)) * 100)),
                    ]);

                    continue;
                }

                $referenceAssets = $shot->assets
                    ->filter(fn ($asset) => $asset->approved_image_id !== null && is_string($asset->approvedImage?->image_url) && $asset->approvedImage->image_url !== '')
                    ->take(4)
                    ->values();

                // Tìm khung hình neo cùng trục camera / cùng cảnh để giữ phòng học đồng nhất nhưng không làm lộn ghế khi đảo góc 180°
                $sceneAnchorUrl = null;
                $sceneAnchorIsReverseAngle = false;
                $currentFacingSubjectId = $this->resolveShotFacingSubjectId($shot);
                $sameSceneCandidates = $storyboard->shots
                    ->filter(fn (Shot $s) => (int) $s->scene_id === (int) $shot->scene_id
                        && (int) $s->id !== (int) $shot->id
                        && (int) $s->order_index < (int) $shot->order_index
                        && $s->activeImageVariant !== null
                        && is_string($s->activeImageVariant->image_url)
                        && trim($s->activeImageVariant->image_url) !== '')
                    ->sortBy('order_index');

                $sameSceneAnchorShot = null;
                if ($sameSceneCandidates->isNotEmpty()) {
                    if ($currentFacingSubjectId > 0) {
                        $sameAxisMatch = $sameSceneCandidates->first(
                            fn (Shot $s) => $this->resolveShotFacingSubjectId($s) === $currentFacingSubjectId
                        );
                        if ($sameAxisMatch !== null) {
                            $sameSceneAnchorShot = $sameAxisMatch;
                        } else {
                            $sameSceneAnchorShot = $sameSceneCandidates->first();
                            $anchorFacingId = $sameSceneAnchorShot !== null ? $this->resolveShotFacingSubjectId($sameSceneAnchorShot) : 0;
                            $sceneAnchorIsReverseAngle = $anchorFacingId > 0 && $anchorFacingId !== $currentFacingSubjectId;
                        }
                    } else {
                        $sameSceneAnchorShot = $sameSceneCandidates->first();
                    }
                }
                if ($sameSceneAnchorShot !== null) {
                    $sceneAnchorUrl = trim((string) $sameSceneAnchorShot->activeImageVariant->image_url);
                }

                $baseMaxRefs = (int) ($frameModel->config_json['max_reference_images'] ?? 4);
                $effectiveModel = $this->resolveEffectiveFrameModel(
                    $frameModel,
                    $referenceAssets->isNotEmpty() || $sceneAnchorUrl !== null,
                    (string) ($project->aspect_ratio ?: '16:9')
                );
                $effectiveCfg = is_array($effectiveModel->config_json) ? $effectiveModel->config_json : [];
                $effectiveSupportsRefs = (bool) ($effectiveCfg['supports_reference_images'] ?? false);
                $effectiveMaxRefs = max(1, (int) ($effectiveCfg['max_reference_images'] ?? $baseMaxRefs));

                $charSliceLimit = ($sceneAnchorUrl !== null && $effectiveSupportsRefs && $effectiveMaxRefs >= 2)
                    ? min(3, $effectiveMaxRefs - 1)
                    : min(4, $effectiveMaxRefs);
                $referenceAssets = $referenceAssets->take($charSliceLimit)->values();

                $referenceImageIds = $referenceAssets
                    ->pluck('approved_image_id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();

                $referenceImages = $referenceAssets
                    ->map(fn ($asset) => [
                        'url' => (string) $asset->approvedImage->image_url,
                        'label' => (string) $asset->name,
                    ])
                    ->all();

                $sceneAnchorIndex = null;
                if ($sceneAnchorUrl !== null && $effectiveSupportsRefs && $effectiveMaxRefs >= 2) {
                    $existingUrls = array_column($referenceImages, 'url');
                    $alreadyIdx = array_search($sceneAnchorUrl, $existingUrls, true);
                    if ($alreadyIdx !== false) {
                        $sceneAnchorIndex = (int) $alreadyIdx;
                    } else {
                        $sceneAnchorIndex = count($referenceImages);
                        $referenceImages[] = [
                            'url' => $sceneAnchorUrl,
                            'label' => 'Scene room setting and lighting continuity anchor',
                        ];
                    }
                }

                $referenceImageUrls = array_column($referenceImages, 'url');

                $effectiveDriver = strtolower(trim((string) ($effectiveModel->driver_key ?: $effectiveModel->provider?->provider_name ?: '')));
                $effectiveUseKie = ($effectiveDriver === 'kie' || ($effectiveDriver === '' && $imageProvider === 'kie')) && $kie->isConfigured();
                $effectiveUseGemini = ! $effectiveUseKie && ($effectiveDriver === 'gemini' || ($effectiveDriver === '' && in_array($imageProvider, ['gemini', 'auto'], true))) && $this->geminiService->isConfigured();

                $promptUsed = $this->buildFramePrompt($project, $shot, $referenceAssets->all(), $sceneAnchorIndex, $sceneAnchorIsReverseAngle);
                $negativePrompt = $this->resolveNegativePrompt($project);
                $frameOptions = [
                    'aspect_ratio' => $project->aspect_ratio ?: '16:9',
                    'negative_prompt' => $negativePrompt,
                    'reference_image_urls' => $referenceImageUrls,
                    'reference_images' => $referenceImages,
                    'model_code' => $effectiveModel->model_code,
                ];
                $attemptNumber++;
                $startedAtHr = hrtime(true);
                $usedProviderId = $effectiveModel->provider_id ?? $providerId;

                try {
                    $guard->ensureCanRunModel($effectiveModel);

                    if ($shotCredits > 0 && $reservation !== null) {
                        $remainingPreferredCost = max(1, $totalToRun - $processedCount) * $shotCredits;
                        $reservation = $walletService->ensureActiveHoldingReservation(
                            $user,
                            $aiJob,
                            $reservation,
                            $shotCredits,
                            $remainingPreferredCost,
                            "frame_shot_{$shot->id}_att_{$attemptNumber}"
                        );
                    }

                    if ($effectiveUseKie) {
                        $generated = $kie->generateImage($promptUsed, $tier, $frameOptions);
                        $usedProviderId = $kieProvider?->id ?? $effectiveModel->provider_id ?? $providerId;
                    } elseif ($effectiveUseGemini) {
                        try {
                            $generated = $this->geminiService->generateImage($promptUsed, $tier, $frameOptions);
                            $usedProviderId = $geminiProvider?->id ?? $effectiveModel->provider_id ?? $providerId;
                        } catch (\Throwable $geminiError) {
                            if (! $this->cloudflareImageService->isConfigured()) {
                                throw $geminiError;
                            }
                            $fallbackOptions = $frameOptions;
                            $fallbackOptions['model_code'] = (string) (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL_CODE);
                            try {
                                $generated = $this->cloudflareImageService->generateImage($promptUsed, $tier, $fallbackOptions);
                                $usedProviderId = $cloudflareProvider->id;
                            } catch (\Throwable $fallbackError) {
                                throw new \RuntimeException(
                                    'Gemini Image thất bại ('.$geminiError->getMessage().'); Cloudflare dự phòng thất bại ('.$fallbackError->getMessage().')',
                                    0,
                                    $geminiError
                                );
                            }
                        }
                    } else {
                        $generated = $this->cloudflareImageService->generateImage($promptUsed, $tier, $frameOptions);
                        $usedProviderId = $cloudflareProvider->id;
                    }

                    $stored = $this->storeFrameImage($project, $shot, $generated['base64'], $generated['mime_type']);
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);

                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $usedProviderId,
                        'response_code' => '200',
                        'error_message' => null,
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    try {
                        $variant = DB::transaction(function () use ($aiJob, $user, $project, $shot, $stored, $promptUsed, $tier, $referenceImageIds, $usedProviderId, $geminiProvider, $kieProvider, $effectiveModel, $effectiveDriver, $reservation, $shotCredits, $shotProviderCostVnd, $walletService, $guard) {
                            if ($reservation !== null && $shotCredits > 0) {
                                $walletService->commitCredits(
                                    $reservation,
                                    $shotCredits,
                                    AiModel::TASK_FRAME,
                                    $shotProviderCostVnd,
                                    "frame_commit_{$aiJob->id}_shot_{$shot->id}"
                                );
                            }

                            $variant = ShotImageVariant::create([
                                'shot_id' => $shot->id,
                                'image_url' => $stored['url'],
                                'cloudinary_public_id' => $stored['public_id'],
                                'prompt_used' => $promptUsed,
                                'tier' => $tier,
                                'reference_image_ids_json' => $referenceImageIds,
                                'ai_job_id' => $aiJob->id,
                            ]);

                            $shot->update([
                                'active_image_variant_id' => $variant->id,
                            ]);
                            $shot->setRelation('activeImageVariant', $variant);

                            $modelUsed = match ($usedProviderId) {
                                $kieProvider?->id => ($effectiveDriver === 'kie' && $effectiveModel->model_code)
                                    ? $effectiveModel->model_code
                                    : (string) config('services.kie.image_model', 'nano-banana-3'),
                                $geminiProvider?->id => ($effectiveDriver === 'gemini' && $effectiveModel->model_code)
                                    ? $effectiveModel->model_code
                                    : (string) config('services.gemini.image_model', 'gemini-3.1-flash-image'),
                                default => ($effectiveModel->model_code ?: (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL_CODE)),
                            };

                            $this->aiQuotaService->consumeImageTurn(
                                $user,
                                $tier,
                                $project->id,
                                [
                                    'feature' => 'shot_frame',
                                    'shot_id' => $shot->id,
                                    'variant_id' => $variant->id,
                                    'model' => $modelUsed,
                                ],
                                "frame_job_{$aiJob->id}_shot_{$shot->id}",
                                $aiJob->id
                            );

                            $guard->recordUsageSuccess([
                                'user_id' => $user->id,
                                'project_id' => $project->id,
                                'provider_id' => $usedProviderId,
                                'model_id' => $effectiveModel->id,
                                'ai_job_id' => $aiJob->id,
                                'task_type' => AiModel::TASK_FRAME,
                                'credits_charged' => $shotCredits,
                                'provider_cost_vnd' => $shotProviderCostVnd,
                            ]);

                            return $variant;
                        });
                    } catch (\Throwable $persistError) {
                        $this->cleanupStoredImage($stored['public_id'] ?? null);
                        throw $persistError;
                    }

                    $creditsCommitted += $shotCredits;
                    $generatedVariantIds[] = $variant->id;
                } catch (AiServiceUnavailableException $e) {
                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                    break;
                } catch (QuotaExceededException $e) {
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);
                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $usedProviderId,
                        'response_code' => '403',
                        'error_message' => $e->getMessage(),
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $skippedDueToQuota += max(1, $totalToRun - $processedCount);
                    break;
                } catch (\Throwable $e) {
                    $elapsedMs = (int) round((hrtime(true) - $startedAtHr) / 1_000_000);
                    AiJobAttempt::create([
                        'job_id' => $aiJob->id,
                        'attempt_number' => $attemptNumber,
                        'provider_id' => $usedProviderId,
                        'response_code' => $this->extractErrorCode($e),
                        'error_message' => $e->getMessage(),
                        'execution_time_ms' => $elapsedMs,
                    ]);

                    $guard->recordUsageFailure([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'provider_id' => $usedProviderId,
                        'model_id' => $frameModel->id,
                        'ai_job_id' => $aiJob->id,
                        'task_type' => AiModel::TASK_FRAME,
                        'error_message' => $e->getMessage(),
                    ]);

                    $failedShots[] = [
                        'shot_number' => (int) $shot->shot_number,
                        'error' => $e->getMessage(),
                    ];
                }

                $processedCount++;
                $aiJob->update([
                    'progress' => min(99, (int) floor(($processedCount / max(1, $totalToRun)) * 100)),
                ]);
            }

            $creditsRefunded = 0;
            if ($reservation !== null) {
                $freshReservation = $reservation->fresh();
                $creditsRefunded = (int) ($freshReservation?->held_amount ?? 0);
                if ($creditsRefunded > 0 || $freshReservation?->status === 'holding') {
                    $walletService->releaseCredits($freshReservation, AiModel::TASK_FRAME);
                }
            }

            $allFailed = empty($generatedVariantIds) && ! empty($failedShots);
            $resultJson = [
                'generated_count' => count($generatedVariantIds),
                'variant_ids' => $generatedVariantIds,
                'failed_shots' => $failedShots,
                'skipped_due_to_quota' => $skippedDueToQuota,
                'credits_committed' => $creditsCommitted,
                'credits_refunded' => $creditsRefunded,
                'tier' => $tier,
            ];

            $aiJob->update([
                'status' => $allFailed ? 'FAILED' : 'COMPLETED',
                'progress' => 100,
                'error_message' => $allFailed ? ($failedShots[0]['error'] ?? 'Không thể tạo khung hình.') : (! empty($failedShots) ? ($failedShots[0]['error'] ?? null) : null),
                'result_json' => $resultJson,
                'finished_at' => now(),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'GENERATE_SHOT_FRAMES',
                'entity_name' => 'shot_image_variants',
                'entity_id' => (string) $storyboard->id,
                'meta_json' => json_encode([
                    'ai_job_id' => $aiJob->id,
                    'episode_id' => $episode->id,
                    'generated_count' => count($generatedVariantIds),
                    'failed_count' => count($failedShots),
                    'credits_committed' => $creditsCommitted,
                    'tier' => $tier,
                ]),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            if ($reservation !== null) {
                $freshReservation = $reservation->fresh();
                if ($freshReservation && $freshReservation->status === 'holding') {
                    $walletService->releaseCredits($freshReservation, AiModel::TASK_FRAME);
                }
            }

            throw $e;
        }
    }

    private function resolveActiveImageModel(string $tier): AiModel
    {
        $imageProvider = strtolower(trim((string) config('services.image.provider', 'cloudflare')));
        $kie = $this->kieService ?? app(KieService::class);

        $defaultFrame = AiModel::with('provider')
            ->where('task_type', AiModel::TASK_FRAME)
            ->where('is_default_for_task', true)
            ->where('is_active', true)
            ->first();

        if ($defaultFrame !== null) {
            $driverName = strtolower(trim((string) ($defaultFrame->driver_key ?: $defaultFrame->provider?->provider_name ?: '')));
            $driverReady = match ($driverName) {
                'kie' => $kie->isConfigured(),
                'gemini' => $this->geminiService->isConfigured(),
                default => $this->cloudflareImageService->isConfigured(),
            };
            if ($driverReady) {
                return $defaultFrame;
            }
        }

        if ($imageProvider === 'kie' && $kie->isConfigured()) {
            $provider = AiProvider::firstOrCreate(
                ['provider_name' => 'kie'],
                ['is_active' => true]
            );
            $modelCode = trim((string) (config('services.kie.image_model') ?: 'nano-banana-3'));

            return AiModel::firstOrCreate(
                [
                    'provider_id' => $provider->id,
                    'model_code' => $modelCode,
                ],
                [
                    'display_name' => 'Kie Nano Banana 3',
                    'model_type' => 'image',
                    'task_type' => AiModel::TASK_FRAME,
                    'driver_key' => 'kie',
                    'tier' => $tier,
                    'credits_per_unit' => 1,
                    'is_active' => true,
                ]
            );
        }

        return $this->resolveCloudflareModel($tier);
    }

    private function resolveCloudflareModel(string $tier): AiModel
    {
        $provider = AiProvider::firstOrCreate(
            ['provider_name' => 'cloudflare'],
            ['is_active' => true]
        );

        $modelCode = trim((string) (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL_CODE));

        return AiModel::firstOrCreate(
            [
                'provider_id' => $provider->id,
                'model_code' => $modelCode,
            ],
            [
                'display_name' => $modelCode === self::DEFAULT_MODEL_CODE
                    ? 'Cloudflare Flux 1 Schnell'
                    : $modelCode,
                'model_type' => 'image',
                'tier' => $tier,
                'credits_per_unit' => 1,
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
            throw ValidationException::withMessages(['storyboard' => ['Tập này chưa có bảng phân cảnh.']]);
        }

        /** @var Shot|null $shot */
        $shot = $storyboard->shots()->where('shot_number', $shotNumber)->first();
        if (! $shot) {
            throw ValidationException::withMessages(['shot_number' => ["Không tìm thấy cú máy {$shotNumber}."]]);
        }

        $variant = $shot->imageVariants()->where('id', $variantId)->first();
        if (! $variant) {
            throw ValidationException::withMessages(['variant_id' => ['Biến thể khung hình không thuộc cú máy này.']]);
        }

        $shot->update(['active_image_variant_id' => $variant->id]);

        return $storyboard->fresh([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets.approvedImage',
            'shots.activeImageVariant',
            'shots.imageVariants',
            'shots.activeVideoVariant.aiModel.provider',
            'shots.videoVariants.aiModel.provider',
            'shots.activeAudio.voice',
        ]);
    }

    private function resolveShotFacingSubjectId(Shot $shot): int
    {
        if ((int) ($shot->speaker_asset_id ?? 0) > 0) {
            return (int) $shot->speaker_asset_id;
        }

        $speakerName = mb_strtolower(trim((string) ($shot->speaker_name ?? '')), 'UTF-8');
        if ($speakerName !== '' && $shot->relationLoaded('assets')) {
            $matched = $shot->assets->first(
                fn ($asset) => mb_strtolower(trim((string) ($asset->name ?? '')), 'UTF-8') === $speakerName
            );
            if ($matched !== null) {
                return (int) $matched->id;
            }
        }

        if ($shot->relationLoaded('assets') && $shot->assets->count() === 1) {
            return (int) $shot->assets->first()->id;
        }

        return 0;
    }

    /**
     * @param  array<int, ProjectAsset>  $referenceAssets
     */
    private function buildFramePrompt(Project $project, Shot $shot, array $referenceAssets = [], ?int $sceneAnchorIndex = null, bool $sceneAnchorIsReverseAngle = false): string
    {
        $shotSizeEnglish = match (trim((string) $shot->shot_size)) {
            'Viễn cảnh' => 'Extreme wide establishing shot',
            'Toàn cảnh' => 'Wide full establishing shot',
            'Trung cảnh' => 'Medium shot',
            'Qua vai (OTS)' => 'Over-the-shoulder cinematic framing shot',
            'Trung cận động' => 'Dynamic medium close-up action shot',
            'Cận cảnh' => 'Close-up expressive portrait shot',
            'Đặc tả' => 'Extreme close-up detail shot',
            default => 'Cinematic medium shot',
        };

        $visualPrompt = trim((string) $shot->visual_prompt);
        if ($visualPrompt !== '' && $this->containsVietnameseDiacritics($visualPrompt)) {
            $visualPrompt = $this->geminiService->translateVisualTextToEnglish(
                $visualPrompt,
                "shot keyframe visual prompt for project '{$project->title}'"
            );
        }

        if ($visualPrompt !== '' && ! $this->containsVietnameseDiacritics($visualPrompt)) {
            $sceneVisual = $this->stripLeadingShotSize($visualPrompt, $shotSizeEnglish);
        } else {
            $fallbackDesc = trim((string) ($shot->description ?? ''));
            if ($fallbackDesc !== '' && $this->containsVietnameseDiacritics($fallbackDesc)) {
                $fallbackDesc = $this->geminiService->translateVisualTextToEnglish(
                    $fallbackDesc,
                    "shot description for project '{$project->title}'"
                );
            }
            $sceneVisual = ($fallbackDesc !== '' && ! $this->containsVietnameseDiacritics($fallbackDesc))
                ? $this->stripLeadingShotSize($fallbackDesc, $shotSizeEnglish)
                : 'Characters frozen in a dramatic storytelling pose, natural facial expression, cohesive scene staging';
        }

        $refIndexByAssetId = [];
        foreach (array_values($referenceAssets) as $idx => $refAsset) {
            $refIndexByAssetId[$refAsset->id] = $idx;
        }

        $referenceBindings = $shot->assets
            ->take(4)
            ->map(function ($asset) use ($refIndexByAssetId) {
                $anchorEn = trim((string) ($asset->lock_metadata_json['anchor_traits_en'] ?? ''));
                $desc = trim((string) ($asset->description ?? ''));
                if ($desc !== '' && $this->containsVietnameseDiacritics($desc)) {
                    $desc = $this->geminiService->translateVisualTextToEnglish($desc, "character appearance for {$asset->name}");
                }
                $shortDesc = ($desc !== '' && ! $this->containsVietnameseDiacritics($desc))
                    ? rtrim($desc, '. ')
                    : '';
                if ($anchorEn !== '' && ! str_contains(strtolower($shortDesc), strtolower($anchorEn))) {
                    $shortDesc = $shortDesc !== '' ? "{$anchorEn}, {$shortDesc}" : $anchorEn;
                }

                if (isset($refIndexByAssetId[$asset->id])) {
                    $imageIndex = $refIndexByAssetId[$asset->id];
                    $tail = $shortDesc !== '' ? ", {$shortDesc}" : '';

                    return "{$asset->name} (exact face, hair, and identity from image {$imageIndex}{$tail})";
                }

                if ($shortDesc !== '') {
                    return "{$asset->name} ({$shortDesc})";
                }

                return "{$asset->name} (consistent character appearance)";
            })
            ->implode('; ');

        $visualStyle = trim((string) ($project->visualStyle?->style_prompt ?: ($project->visualStyle?->name ?? '')));
        if ($visualStyle !== '' && $this->containsVietnameseDiacritics($visualStyle) && $this->geminiService->isConfigured()) {
            $visualStyle = $this->geminiService->translateVisualTextToEnglish(
                $visualStyle,
                "visual art style for project '{$project->title}'"
            );
        }
        $visualStyle = ($visualStyle !== '' && ! $this->containsVietnameseDiacritics($visualStyle))
            ? rtrim($visualStyle, '. ')
            : '';

        $contextDetails = array_filter([
            $project->context?->era ? "era: {$project->context->era}" : null,
            $project->context?->place ? "setting: {$project->context->place}" : null,
            $project->context?->costume ? "costume: {$project->context->costume}" : null,
            $project->context?->architecture ? "architecture: {$project->context->architecture}" : null,
        ]);
        $productionContext = implode(', ', $contextDetails);
        if ($productionContext !== '' && $this->containsVietnameseDiacritics($productionContext)) {
            if ($this->geminiService->isConfigured()) {
                $translatedContext = $this->geminiService->translateVisualTextToEnglish(
                    $productionContext,
                    "production context (era, setting, costume, architecture) for project '{$project->title}'"
                );
                $productionContext = ! $this->containsVietnameseDiacritics($translatedContext) ? rtrim($translatedContext, '. ') : '';
            } else {
                // Bỏ qua các đoạn chưa dịch được khi tắt Gemini để tránh lọt chữ có dấu vào prompt ảnh tiếng Anh
                $englishContextParts = array_values(array_filter(
                    $contextDetails,
                    fn (string $part): bool => ! $this->containsVietnameseDiacritics($part)
                ));
                $productionContext = implode(', ', $englishContextParts);
            }
        }

        // Khử lặp nếu `visual_prompt` từ Stage 5 đã nhúng y nguyên mô tả style
        if ($visualStyle !== '' && str_contains(strtolower($sceneVisual), strtolower($visualStyle))) {
            $visualStyle = '';
        }

        // Phân biệt cú máy CÓ nhân vật vs cú máy thuần phong cảnh/đạo cụ (tránh AI tự vẽ thêm người lạ)
        $hasCharacterAsset = $shot->assets->contains(fn ($asset) => ($asset->asset_type ?: 'character') === 'character');
        $isSceneryOrPropOnly = ! $hasCharacterAsset && $shot->dialogue_kind !== 'dialogue';

        if ($isSceneryOrPropOnly && $visualStyle !== '') {
            $visualStyle = $this->stripHumanActorStyleTerms($visualStyle);
        }

        $templateCode = $isSceneryOrPropOnly
            ? PromptTemplateService::CODE_SHOT_FRAME_SCENERY
            : PromptTemplateService::CODE_SHOT_FRAME;

        $sceneAnchorInstruction = '';
        if ($sceneAnchorIndex !== null) {
            $sceneAnchorInstruction = $sceneAnchorIsReverseAngle
                ? "180-degree reverse camera angle inside the SAME physical room as image {$sceneAnchorIndex}: keep identical wall paint color, window trim style, furniture material, school uniforms, nametags, and lighting warmth, while turning the camera to face the opposite side/seat of the room (do NOT place the speaking character in the opposite character's seat or clone the exact same background wall)"
                : "Maintain exact identical room architecture, background wall, window/furniture positions, uniforms, and lighting continuity from image {$sceneAnchorIndex} (same camera direction and physical classroom/set)";
        }

        $locationLock = '';
        $planScenes = $shot->storyboard?->director_plan_json['scenes'] ?? [];
        $sceneOrder = (int) ($shot->scene?->scene_order ?? 0);
        if (is_array($planScenes) && $sceneOrder > 0) {
            foreach ($planScenes as $planScene) {
                if (is_array($planScene) && (int) ($planScene['scene_order'] ?? 0) === $sceneOrder) {
                    $candidateLock = trim((string) ($planScene['location_lock_en'] ?? ''));
                    if ($candidateLock !== '' && ! $this->containsVietnameseDiacritics($candidateLock) && ! str_contains(strtolower($sceneVisual), strtolower($candidateLock))) {
                        $locationLock = rtrim($candidateLock, '. ');
                    }
                    break;
                }
            }
        }

        // Khóa trang phục từ ProjectContext vào luồng chính để các cú toàn cảnh hành động không tự bịa trang phục khác (vd áo bóng đá)
        if (! $isSceneryOrPropOnly) {
            $rawCostume = trim((string) ($project->context?->costume ?? ''));
            if ($rawCostume !== '') {
                $costumeEn = $this->containsVietnameseDiacritics($rawCostume) && $this->geminiService->isConfigured()
                    ? $this->geminiService->translateVisualTextToEnglish($rawCostume, "character wardrobe lock for project '{$project->title}'")
                    : $rawCostume;
                $costumeEn = ! $this->containsVietnameseDiacritics($costumeEn) ? rtrim(trim($costumeEn), '. ') : '';
                if ($costumeEn !== '' && ! str_contains(strtolower($sceneVisual), strtolower($costumeEn))) {
                    $wardrobeClause = "strictly wearing exact locked wardrobe: {$costumeEn}";
                    $locationLock = $locationLock !== '' ? "{$locationLock}; {$wardrobeClause}" : $wardrobeClause;
                }
            }
        }

        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $rendered = $templateService->render($templateCode, [
            'shot_size_instruction' => $shotSizeEnglish,
            'scene_visual' => $sceneVisual,
            'reference_bindings' => $referenceBindings,
            'scene_anchor_instruction' => $sceneAnchorInstruction,
            'location_lock' => $locationLock,
            'visual_style' => $visualStyle,
            'production_context' => $productionContext,
            'aspect_ratio' => $project->aspect_ratio ?: '16:9',
            'quality_hint' => 'natural film lighting, realistic textures',
            'negative_prompt' => $this->resolveNegativePrompt($project, $isSceneryOrPropOnly),
        ]);

        return $rendered['prompt'];
    }

    /**
     * Khi shot có ảnh tham chiếu nhân vật hoặc dùng tỉ lệ khác 1:1 mà model mặc định không hỗ trợ (vd flux-1-schnell),
     * ưu tiên chọn model hỗ trợ reference/aspect tương đương đã sẵn sàng trên hệ thống (không làm thay đổi chi phí).
     */
    private function resolveEffectiveFrameModel(AiModel $selectedModel, bool $hasReferenceImages, string $aspectRatio): AiModel
    {
        $cfg = is_array($selectedModel->config_json) ? $selectedModel->config_json : [];
        $supportsRefs = (bool) ($cfg['supports_reference_images'] ?? false);
        $needsUpgradeForRefs = $hasReferenceImages && ! $supportsRefs;
        $needsUpgradeForAspect = str_contains(strtolower((string) $selectedModel->model_code), 'flux-1-schnell')
            && trim($aspectRatio) !== '1:1';

        if (! $needsUpgradeForRefs && ! $needsUpgradeForAspect) {
            return $selectedModel;
        }

        $kie = $this->kieService ?? app(KieService::class);
        $candidates = AiModel::with('provider')
            ->where('task_type', AiModel::TASK_FRAME)
            ->where('is_active', true)
            ->where('id', '!=', $selectedModel->id)
            ->orderByDesc('is_default_for_task')
            ->orderBy('sort_order')
            ->get();

        // Ưu tiên giữ cùng driver nếu có model xịn hơn (vd flux-1-schnell -> flux-2-dev) trước khi đổi driver
        $selectedDriver = strtolower(trim((string) ($selectedModel->driver_key ?: $selectedModel->provider?->provider_name ?: '')));
        $ordered = $candidates->sortByDesc(function (AiModel $m) use ($selectedDriver): int {
            $d = strtolower(trim((string) ($m->driver_key ?: $m->provider?->provider_name ?: '')));

            return $d === $selectedDriver ? 1 : 0;
        });

        foreach ($ordered as $candidate) {
            $candCfg = is_array($candidate->config_json) ? $candidate->config_json : [];
            if ($hasReferenceImages && empty($candCfg['supports_reference_images'])) {
                continue;
            }
            $driver = strtolower(trim((string) ($candidate->driver_key ?: $candidate->provider?->provider_name ?: '')));
            $ready = match ($driver) {
                'kie' => $kie->isConfigured(),
                'gemini' => $this->geminiService->isConfigured(),
                default => $this->cloudflareImageService->isConfigured(),
            };
            if ($ready) {
                return $candidate;
            }
        }

        return $selectedModel;
    }

    private function stripHumanActorStyleTerms(string $visualStyle): string
    {
        $patterns = [
            '/,?\s*real\s+human\s+actor\s+with\s+natural\s+skin\s+pores\s*,?/iu',
            '/,?\s*subtle\s+natural\s+blemishes\s*,?/iu',
            '/,?\s*(?:and\s+)?lifelike\s+eyes\s*,?/iu',
            '/,?\s*natural\s+human\s+skin\s+texture\s*,?/iu',
        ];
        $cleaned = preg_replace($patterns, ', ', $visualStyle) ?? $visualStyle;
        $cleaned = preg_replace('/\s*,\s*,+\s*/u', ', ', $cleaned) ?? $cleaned;

        return trim($cleaned, " \t\n\r\0\x0B,.");
    }

    private function resolveNegativePrompt(Project $project, bool $sceneryOnly = false): string
    {
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $templateCode = $sceneryOnly
            ? PromptTemplateService::CODE_SHOT_FRAME_SCENERY
            : PromptTemplateService::CODE_SHOT_FRAME;
        $defaultGuard = $templateService->getNegativeGuard($templateCode);
        $custom = trim((string) ($project->context?->negative_prompt ?? ''));

        if ($custom !== '' && $this->containsVietnameseDiacritics($custom) && $this->geminiService->isConfigured()) {
            $custom = $this->geminiService->translateVisualTextToEnglish(
                $custom,
                "negative prompt items to avoid for project '{$project->title}'"
            );
        }
        if ($custom !== '' && $this->containsVietnameseDiacritics($custom)) {
            $custom = '';
        }

        return PromptTemplateService::dedupeCommaList($custom, $defaultGuard);
    }

    private function stripLeadingShotSize(string $text, string $shotSizeEnglish): string
    {
        $clean = rtrim(trim($text), '. ');
        if ($clean === '') {
            return '';
        }

        $pattern = '/^(?:'.preg_quote($shotSizeEnglish, '/').'|extreme wide establishing shot|extreme wide shot|wide full establishing shot|wide establishing shot|over-the-shoulder cinematic framing shot|dynamic medium close-up action shot|close-up expressive portrait shot|extreme close-up detail shot)(?:\s+of\b\s*|\s*[:,.-]\s*|\s+)/iu';
        $stripped = preg_replace($pattern, '', $clean, 1);

        if (is_string($stripped) && trim($stripped) !== '') {
            return ucfirst(trim($stripped));
        }

        return $clean;
    }

    private function containsVietnameseDiacritics(string $text): bool
    {
        return (bool) preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $text);
    }

    /**
     * @return array{url: string, public_id: string}
     */
    private function storeFrameImage(Project $project, Shot $shot, string $base64, string $mimeType): array
    {
        if ($this->cloudinaryService->isConfigured()) {
            return $this->cloudinaryService->uploadBase64Image(
                $base64,
                $mimeType,
                "storytoscene/projects/{$project->id}/frames/shot-{$shot->id}"
            );
        }

        return $this->cloudinaryService->storePublicBase64Image(
            "frame-images/project-{$project->id}/shot-{$shot->id}-".Str::uuid(),
            $base64,
            $mimeType,
            'local/'
        );
    }

    private function cleanupStoredImage(?string $publicId): void
    {
        if (! is_string($publicId) || trim($publicId) === '') {
            return;
        }

        try {
            if (str_starts_with($publicId, 'local/')) {
                Storage::disk('public')->delete(substr($publicId, strlen('local/')));
            } else {
                $this->cloudinaryService->deleteImage($publicId);
            }
        } catch (\Throwable) {
            // Bỏ qua lỗi dọn file mồ côi để không che khuất lỗi gốc
        }
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        if ($episode->project_id !== $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }
}

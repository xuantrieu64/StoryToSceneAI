<?php

namespace App\Services\Storyboard;

use App\Exceptions\QuotaExceededException;
use App\Jobs\GenerateShotFramesJob;
use App\Models\AiJob;
use App\Models\AiJobAttempt;
use App\Models\AiModel;
use App\Models\AiProvider;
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
use App\Services\Ai\PromptTemplateService;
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

        return Cache::lock("dispatch:generate_frames:ep:{$episode->id}", 10)->block(5, function () use ($user, $project, $episode, $targets, $tier) {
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

            $this->aiQuotaService->ensureCanGenerateImage($user, $tier);

            $model = $this->resolveActiveImageModel($tier);
            $targetShotNumbers = $uncoveredTargets->pluck('shot_number')->map(fn ($n) => (int) $n)->values()->all();

            return DB::transaction(function () use ($user, $project, $episode, $model, $targetShotNumbers, $tier) {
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
                    ],
                ]);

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

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.scene',
                'shots.assets.approvedImage',
            ])
            ->first();

        if (! $storyboard || $storyboard->shots->isEmpty()) {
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

        $quotaInfo = $this->aiQuotaService->ensureCanGenerateImage($user, $tier);
        $allowedCount = min($targets->count(), $quotaInfo['remaining']);
        $targetsToRun = $targets->take($allowedCount);
        $skippedDueToQuota = max(0, $targets->count() - $targetsToRun->count());

        $imageProvider = strtolower(trim((string) config('services.image.provider', 'cloudflare')));
        $kie = $this->kieService ?? app(KieService::class);
        $useKie = $imageProvider === 'kie' && $kie->isConfigured();
        $useGeminiMultimodal = ! $useKie && in_array($imageProvider, ['gemini', 'auto'], true) && $this->geminiService->isConfigured();
        $kieProvider = $useKie
            ? AiProvider::firstOrCreate(['provider_name' => 'kie'], ['is_active' => true])
            : null;
        $geminiProvider = $useGeminiMultimodal
            ? AiProvider::firstOrCreate(['provider_name' => 'gemini'], ['is_active' => true])
            : null;
        $cloudflareProvider = AiProvider::firstOrCreate(['provider_name' => 'cloudflare'], ['is_active' => true]);
        $providerId = $kieProvider?->id ?? $geminiProvider?->id ?? $aiJob->model?->provider_id ?? $cloudflareProvider->id;

        $totalToRun = $targetsToRun->count();
        $processedCount = 0;
        $generatedVariantIds = [];
        $failedShots = [];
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

            $referenceImageUrls = array_column($referenceImages, 'url');

            $promptUsed = $this->buildFramePrompt($project, $shot, $referenceAssets->all());
            $negativePrompt = $this->resolveNegativePrompt($project);
            $frameOptions = [
                'aspect_ratio' => $project->aspect_ratio ?: '16:9',
                'negative_prompt' => $negativePrompt,
                'reference_image_urls' => $referenceImageUrls,
                'reference_images' => $referenceImages,
            ];
            $attemptNumber++;
            $startedAtHr = hrtime(true);
            $usedProviderId = $providerId;

            try {
                if ($useKie) {
                    $generated = $kie->generateImage($promptUsed, $tier, $frameOptions);
                    $usedProviderId = $kieProvider?->id ?? $providerId;
                } elseif ($useGeminiMultimodal) {
                    try {
                        $generated = $this->geminiService->generateImage($promptUsed, $tier, $frameOptions);
                        $usedProviderId = $geminiProvider?->id ?? $providerId;
                    } catch (\Throwable $geminiError) {
                        if (! $this->cloudflareImageService->isConfigured()) {
                            throw $geminiError;
                        }
                        $generated = $this->cloudflareImageService->generateImage($promptUsed, $tier, $frameOptions);
                        $usedProviderId = $cloudflareProvider->id;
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
                    $variant = DB::transaction(function () use ($aiJob, $user, $project, $shot, $stored, $promptUsed, $tier, $referenceImageIds, $usedProviderId, $geminiProvider, $kieProvider) {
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

                        $modelUsed = match ($usedProviderId) {
                            $kieProvider?->id => (string) config('services.kie.image_model', 'nano-banana-3'),
                            $geminiProvider?->id => (string) config('services.gemini.image_model', 'gemini-3.1-flash-image'),
                            default => (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL_CODE),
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

                        return $variant;
                    });
                } catch (\Throwable $persistError) {
                    $this->cleanupStoredImage($stored['public_id'] ?? null);
                    throw $persistError;
                }

                $generatedVariantIds[] = $variant->id;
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

        $allFailed = empty($generatedVariantIds) && ! empty($failedShots);
        $resultJson = [
            'generated_count' => count($generatedVariantIds),
            'variant_ids' => $generatedVariantIds,
            'failed_shots' => $failedShots,
            'skipped_due_to_quota' => $skippedDueToQuota,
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
                'tier' => $tier,
            ]),
            'created_at' => now(),
        ]);
    }

    private function resolveActiveImageModel(string $tier): AiModel
    {
        $imageProvider = strtolower(trim((string) config('services.image.provider', 'cloudflare')));
        $kie = $this->kieService ?? app(KieService::class);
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

    /**
     * @param  array<int, ProjectAsset>  $referenceAssets
     */
    private function buildFramePrompt(Project $project, Shot $shot, array $referenceAssets = []): string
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
            $sceneVisual = rtrim($visualPrompt, '. ');
        } else {
            $fallbackDesc = trim((string) ($shot->description ?? ''));
            if ($fallbackDesc !== '' && $this->containsVietnameseDiacritics($fallbackDesc)) {
                $fallbackDesc = $this->geminiService->translateVisualTextToEnglish(
                    $fallbackDesc,
                    "shot description for project '{$project->title}'"
                );
            }
            $sceneVisual = ($fallbackDesc !== '' && ! $this->containsVietnameseDiacritics($fallbackDesc))
                ? rtrim($fallbackDesc, '. ')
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
        $contextDetails = array_filter([
            $project->context?->era ? "era: {$project->context->era}" : null,
            $project->context?->place ? "setting: {$project->context->place}" : null,
            $project->context?->costume ? "costume: {$project->context->costume}" : null,
            $project->context?->architecture ? "architecture: {$project->context->architecture}" : null,
        ]);

        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $rendered = $templateService->render(PromptTemplateService::CODE_SHOT_FRAME, [
            'shot_size_instruction' => $shotSizeEnglish,
            'scene_visual' => $sceneVisual,
            'reference_bindings' => $referenceBindings,
            'visual_style' => rtrim($visualStyle, '. '),
            'production_context' => implode(', ', $contextDetails),
            'aspect_ratio' => $project->aspect_ratio ?: '16:9',
            'quality_hint' => 'natural film lighting, realistic textures',
            'negative_prompt' => $this->resolveNegativePrompt($project),
        ]);

        return $rendered['prompt'];
    }

    private function resolveNegativePrompt(Project $project): string
    {
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $defaultGuard = $templateService->getNegativeGuard(PromptTemplateService::CODE_SHOT_FRAME);
        $custom = trim((string) ($project->context?->negative_prompt ?? ''));

        if ($custom === '') {
            return $defaultGuard;
        }

        return $defaultGuard !== '' ? "{$custom}, {$defaultGuard}" : $custom;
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

        $ext = match ($mimeType) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        $relativePath = "frame-images/project-{$project->id}/shot-{$shot->id}-".Str::uuid().".{$ext}";
        $binary = base64_decode($base64, true);
        Storage::disk('public')->put($relativePath, $binary !== false ? $binary : $base64);

        return [
            'url' => Storage::disk('public')->url($relativePath),
            'public_id' => 'local/'.$relativePath,
        ];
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

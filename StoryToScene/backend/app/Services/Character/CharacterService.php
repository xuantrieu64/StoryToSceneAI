<?php

namespace App\Services\Character;

use App\Exceptions\AiServiceUnavailableException;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectAssetImage;
use App\Models\Shot;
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
use App\Services\Storyboard\CascadeCleanupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CharacterService
{
    public function __construct(
        private CloudflareImageService $cloudflareImageService,
        private AiQuotaService $aiQuotaService,
        private CloudinaryService $cloudinaryService,
        private ?GeminiService $geminiService = null,
        private ?CascadeCleanupService $cascadeCleanup = null,
        private ?PromptTemplateService $promptTemplateService = null,
        private ?KieService $kieService = null,
        private ?ProviderGuardService $providerGuard = null,
        private ?PricingService $pricingService = null,
        private ?CreditWalletService $creditWalletService = null,
    ) {}

    public function listCharacters(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        $assets = $project->assets()
            ->where('asset_type', 'character')
            ->with([
                'approvedImage',
                'images' => fn ($q) => $q->orderBy('version_number'),
            ])
            ->orderBy('id')
            ->get();

        return [
            'characters' => $assets,
            'quota' => $this->aiQuotaService->formatImageQuotaSummary($user),
            'image_ai_configured' => $this->cloudflareImageService->isConfigured(),
        ];
    }

    public function getCharacter(User $user, Project $project, ProjectAsset $asset): array
    {
        $this->authorizeAsset($user, $project, $asset);

        $asset->load([
            'approvedImage',
            'images' => fn ($q) => $q->orderBy('version_number'),
        ]);

        return [
            'character' => $asset,
            'quota' => $this->aiQuotaService->formatImageQuotaSummary($user),
            'image_ai_configured' => $this->cloudflareImageService->isConfigured(),
        ];
    }

    public function createCharacter(User $user, Project $project, array $data): ProjectAsset
    {
        $this->authorizeProject($user, $project);

        $assetType = $data['asset_type'] ?? 'character';
        $name = trim(preg_replace('/\s+/u', ' ', (string) $data['name']) ?? $data['name']);

        $duplicate = $project->assets()
            ->where('asset_type', $assetType)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => ["Đã có “{$name}” trong dự án. Tên dùng để nhận diện nên không được trùng."],
            ]);
        }

        return DB::transaction(function () use ($user, $project, $assetType, $name, $data) {
            $asset = ProjectAsset::create([
                'project_id' => $project->id,
                'asset_type' => $assetType,
                'name' => $name,
                'role_type' => $data['role_type'] ?? null,
                'description' => trim((string) $data['description']),
                'is_locked' => false,
                'approved_image_id' => null,
                'lock_metadata_json' => [
                    'episode_ids' => array_values($data['episode_ids'] ?? []),
                ],
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'CREATE_CHARACTER',
                'entity_name' => 'project_assets',
                'entity_id' => (string) $asset->id,
                'created_at' => now(),
            ]);

            return $asset->load(['approvedImage', 'images']);
        });
    }

    public function updateCharacter(User $user, Project $project, ProjectAsset $asset, array $data): ProjectAsset
    {
        $this->authorizeAsset($user, $project, $asset);

        if (isset($data['name'])) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $data['name']) ?? $data['name']);
            $duplicate = $project->assets()
                ->where('asset_type', $asset->asset_type)
                ->where('id', '!=', $asset->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => ["Đã có “{$name}” trong dự án. Tên dùng để nhận diện nên không được trùng."],
                ]);
            }
            $data['name'] = $name;
        }

        if (array_key_exists('is_locked', $data) && $data['is_locked'] === true && $asset->approved_image_id === null) {
            throw ValidationException::withMessages([
                'is_locked' => ['Vui lòng chọn ảnh duyệt (“Dùng ảnh này”) trước khi khóa ngoại hình xuyên cảnh.'],
            ]);
        }

        return DB::transaction(function () use ($project, $asset, $data) {
            $oldName = trim((string) $asset->name);
            $updates = [];

            if (isset($data['name'])) {
                $updates['name'] = $data['name'];
            }
            if (array_key_exists('role_type', $data)) {
                $updates['role_type'] = $data['role_type'];
            }
            if (array_key_exists('description', $data)) {
                $updates['description'] = trim((string) $data['description']);
            }
            if (array_key_exists('is_locked', $data)) {
                $updates['is_locked'] = (bool) $data['is_locked'];
            }
            if (array_key_exists('episode_ids', $data)) {
                $meta = is_array($asset->lock_metadata_json) ? $asset->lock_metadata_json : [];
                $meta['episode_ids'] = array_values($data['episode_ids']);
                $updates['lock_metadata_json'] = $meta;
            }

            if (! empty($updates)) {
                $asset->update($updates);
            }

            if (isset($updates['name'])) {
                Shot::where('speaker_asset_id', $asset->id)
                    ->update(['speaker_name' => $updates['name']]);

                if ($oldName !== '') {
                    Shot::whereHas('storyboard.episode', fn ($q) => $q->where('project_id', $project->id))
                        ->whereNull('speaker_asset_id')
                        ->whereRaw('LOWER(speaker_name) = ?', [mb_strtolower($oldName, 'UTF-8')])
                        ->update([
                            'speaker_asset_id' => $asset->id,
                            'speaker_name' => $updates['name'],
                        ]);
                }
            }

            return $asset->fresh([
                'approvedImage',
                'images' => fn ($q) => $q->orderBy('version_number'),
            ]);
        });
    }

    public function generateImage(User $user, Project $project, ProjectAsset $asset, array $data): array
    {
        $this->authorizeAsset($user, $project, $asset);

        $tier = $data['tier'];
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $pricing = $this->pricingService ?? app(PricingService::class);
        $walletService = $this->creditWalletService ?? app(CreditWalletService::class);

        return Cache::lock("char_image:user:{$user->id}", 30)->block(10, function () use ($user, $project, $asset, $data, $tier, $guard, $pricing, $walletService) {
            $guard->ensureSystemEnabled();

            // Kiểm tra hạn mức tạo ảnh theo gói (plans.daily_std_images_limit / daily_prem_images_limit)
            $this->aiQuotaService->ensureCanGenerateImage($user, $tier);

            $kie = $this->kieService ?? app(KieService::class);
            [$portraitModel, $driverName, $modelUsed] = $this->resolvePortraitModelAndDriver($guard, $kie);

            if ($portraitModel !== null) {
                $guard->ensureCanRunModel($portraitModel);
            } else {
                $providerRow = AiProvider::where('provider_name', $driverName)->first();
                if ($providerRow !== null) {
                    $guard->ensureProviderReady($providerRow);
                }
            }

            $breakdown = $portraitModel !== null
                ? $pricing->estimateBreakdown($portraitModel, 1)
                : ['credits' => 0, 'provider_cost_vnd' => 0.0];
            $creditsCost = (int) $breakdown['credits'];
            $providerCostVnd = (float) $breakdown['provider_cost_vnd'];

            $aiJob = null;
            $reservation = null;
            if ($creditsCost > 0) {
                [$aiJob, $reservation] = DB::transaction(function () use ($user, $project, $asset, $portraitModel, $creditsCost, $tier, $driverName, $modelUsed, $walletService) {
                    $job = AiJob::create([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'ai_model_id' => $portraitModel?->id,
                        'job_type' => 'generate_portrait',
                        'subject_type' => 'project_asset',
                        'subject_id' => $asset->id,
                        'status' => 'RUNNING',
                        'progress' => 10,
                        'started_at' => now(),
                        'payload_json' => [
                            'asset_id' => $asset->id,
                            'tier' => $tier,
                            'driver' => $driverName,
                            'model_code' => $modelUsed,
                        ],
                    ]);

                    $res = $walletService->reserveCredits(
                        $user,
                        $job->id,
                        $creditsCost,
                        AiModel::TASK_PORTRAIT,
                        "reserve_portrait_job_{$job->id}"
                    );

                    return [$job, $res];
                });
            }

            $referenceImages = $this->resolveCharacterReferenceImages($asset, $data);
            $hasReference = ! empty($referenceImages);
            $promptUsed = $this->buildCharacterPrompt($project, $asset, $data['prompt'] ?? null, $hasReference);
            $negativePrompt = $this->resolveCharacterNegativePrompt($project, $hasReference);

            $imageOptions = [
                'aspect_ratio' => '3:4',
                'negative_prompt' => $negativePrompt,
                'reference_images' => $referenceImages,
                'model_code' => $modelUsed,
            ];

            try {
                $generated = match ($driverName) {
                    'kie' => $kie->generateImage($promptUsed, $tier, $imageOptions),
                    'gemini' => ($this->geminiService ?? app(GeminiService::class))->generateImage($promptUsed, $tier, $imageOptions),
                    default => $this->cloudflareImageService->generateImage($promptUsed, $tier, $imageOptions),
                };
                $stored = $this->storeGeneratedImage($project, $asset, $generated['base64'], $generated['mime_type']);
            } catch (AiServiceUnavailableException $e) {
                if ($reservation !== null && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_PORTRAIT);
                }
                $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => $e->getMessage(), 'finished_at' => now()]);
                throw $e;
            } catch (\Throwable $e) {
                if ($reservation !== null && $reservation->status === 'holding') {
                    $walletService->releaseCredits($reservation, AiModel::TASK_PORTRAIT);
                }
                $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => $e->getMessage(), 'finished_at' => now()]);
                $guard->recordUsageFailure([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'provider_id' => $portraitModel?->provider_id,
                    'provider_name' => $driverName,
                    'model_id' => $portraitModel?->id,
                    'ai_job_id' => $aiJob?->id,
                    'task_type' => AiModel::TASK_PORTRAIT,
                    'error_message' => $e->getMessage(),
                ]);
                throw $e;
            }

            try {
                $result = DB::transaction(function () use (
                    $user,
                    $project,
                    $asset,
                    $stored,
                    $promptUsed,
                    $tier,
                    $hasReference,
                    $modelUsed,
                    $driverName,
                    $portraitModel,
                    $aiJob,
                    $reservation,
                    $creditsCost,
                    $providerCostVnd,
                    $walletService,
                    $guard
                ) {
                    if ($reservation !== null && $creditsCost > 0) {
                        $walletService->commitCredits(
                            $reservation,
                            $creditsCost,
                            AiModel::TASK_PORTRAIT,
                            $providerCostVnd,
                            "portrait_commit_{$aiJob->id}"
                        );
                    }

                    $nextVersion = ((int) $asset->images()->max('version_number')) + 1;

                    $image = ProjectAssetImage::create([
                        'asset_id' => $asset->id,
                        'version_number' => $nextVersion,
                        'image_url' => $stored['url'],
                        'cloudinary_public_id' => $stored['public_id'],
                        'prompt_used' => $promptUsed,
                        'tier' => $tier,
                        'ai_job_id' => $aiJob?->id,
                    ]);

                    $assetUpdates = ['visual_prompt' => $promptUsed];
                    if (! $asset->is_locked) {
                        $assetUpdates['approved_image_id'] = $image->id;
                    }
                    $asset->update($assetUpdates);

                    $quota = $this->aiQuotaService->consumeImageTurn($user, $tier, $project->id, [
                        'asset_id' => $asset->id,
                        'image_id' => $image->id,
                        'version_number' => $nextVersion,
                        'with_reference' => $hasReference,
                        'model' => $modelUsed,
                        'credits_charged' => $creditsCost,
                    ]);

                    $aiJob?->update([
                        'status' => 'COMPLETED',
                        'progress' => 100,
                        'result_json' => [
                            'image_id' => $image->id,
                            'credits_charged' => $creditsCost,
                        ],
                        'finished_at' => now(),
                    ]);

                    $guard->recordUsageSuccess([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'provider_id' => $portraitModel?->provider_id,
                        'provider_name' => $driverName,
                        'model_id' => $portraitModel?->id,
                        'ai_job_id' => $aiJob?->id,
                        'task_type' => AiModel::TASK_PORTRAIT,
                        'credits_charged' => $creditsCost,
                        'provider_cost_vnd' => $providerCostVnd,
                    ]);

                    DB::table('activity_logs')->insert([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'action' => 'GENERATE_CHARACTER_IMAGE',
                        'entity_name' => 'project_asset_images',
                        'entity_id' => (string) $image->id,
                        'meta_json' => json_encode([
                            'version_number' => $nextVersion,
                            'tier' => $tier,
                            'credits_charged' => $creditsCost,
                        ]),
                        'created_at' => now(),
                    ]);

                    return [
                        'image' => $image,
                        'quota' => $quota,
                    ];
                });
            } catch (\Throwable $persistError) {
                $this->cleanupStoredImage($stored['public_id'] ?? null);
                if ($reservation !== null && $reservation->fresh()?->status === 'holding') {
                    $walletService->releaseCredits($reservation->fresh(), AiModel::TASK_PORTRAIT);
                }
                $aiJob?->update(['status' => 'FAILED', 'progress' => 100, 'error_message' => $persistError->getMessage(), 'finished_at' => now()]);
                throw $persistError;
            }

            $asset->refresh()->load([
                'approvedImage',
                'images' => fn ($q) => $q->orderBy('version_number'),
            ]);

            return [
                'character' => $asset,
                'image' => $result['image'],
                'quota' => $result['quota'],
            ];
        });
    }

    /**
     * @return array{0: AiModel|null, 1: string, 2: string}
     */
    private function resolvePortraitModelAndDriver(ProviderGuardService $guard, KieService $kie): array
    {
        $configuredProvider = strtolower(trim((string) config('services.image.provider', 'cloudflare')));
        $defaultPortrait = AiModel::with('provider')
            ->where('task_type', AiModel::TASK_PORTRAIT)
            ->where('is_default_for_task', true)
            ->where('is_active', true)
            ->first();

        if ($defaultPortrait !== null) {
            $driverName = strtolower(trim((string) ($defaultPortrait->driver_key ?: $defaultPortrait->provider?->provider_name ?: 'cloudflare')));
            $isDriverConfigured = match ($driverName) {
                'kie' => $kie->isConfigured(),
                'gemini' => (bool) ($this->geminiService?->isConfigured()),
                default => $this->cloudflareImageService->isConfigured(),
            };

            if ($isDriverConfigured) {
                return [$defaultPortrait, $driverName, $defaultPortrait->model_code];
            }
        }

        $preferredModel = $guard->resolveTaskModel(AiModel::TASK_PORTRAIT, null, $configuredProvider);
        $useKie = $configuredProvider === 'kie' && $kie->isConfigured();
        $driverName = $useKie ? 'kie' : ($configuredProvider === 'gemini' && ($this->geminiService?->isConfigured() ?? false) ? 'gemini' : 'cloudflare');
        $modelUsed = $preferredModel !== null && strtolower((string) ($preferredModel->driver_key ?: $preferredModel->provider?->provider_name)) === $driverName
            ? $preferredModel->model_code
            : match ($driverName) {
                'kie' => (string) (config('services.kie.image_model') ?: 'nano-banana-3'),
                'gemini' => (string) (config('services.gemini.image_model') ?: 'gemini-3.1-flash-image'),
                default => (string) (config('services.cloudflare.image_model') ?: '@cf/black-forest-labs/flux-2-dev'),
            };

        $matchedModel = ($preferredModel !== null && strtolower((string) ($preferredModel->driver_key ?: $preferredModel->provider?->provider_name)) === $driverName)
            ? $preferredModel
            : null;

        return [$matchedModel, $driverName, $modelUsed];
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
            // Bỏ qua lỗi dọn file mồ côi
        }
    }

    public function approveImage(User $user, Project $project, ProjectAsset $asset, int $imageId): ProjectAsset
    {
        $this->authorizeAsset($user, $project, $asset);

        $image = $asset->images()->where('id', $imageId)->first();
        if (! $image) {
            throw ValidationException::withMessages([
                'image_id' => ['Ảnh được chọn không thuộc nhân vật này.'],
            ]);
        }

        $asset->update(['approved_image_id' => $image->id]);

        return $asset->fresh([
            'approvedImage',
            'images' => fn ($q) => $q->orderBy('version_number'),
        ]);
    }

    public function deleteCharacter(User $user, Project $project, ProjectAsset $asset): void
    {
        $this->authorizeAsset($user, $project, $asset);

        $images = $asset->images()->get();

        DB::transaction(function () use ($user, $project, $asset) {
            ($this->cascadeCleanup ?? app(CascadeCleanupService::class))->deleteAssetReferences($asset->id);
            $asset->update(['approved_image_id' => null]);
            $asset->images()->delete();
            $asset->delete();

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'DELETE_CHARACTER',
                'entity_name' => 'project_assets',
                'entity_id' => (string) $asset->id,
                'created_at' => now(),
            ]);
        });

        foreach ($images as $image) {
            if ($image->cloudinary_public_id && ! str_starts_with($image->cloudinary_public_id, 'local/')) {
                try {
                    $this->cloudinaryService->deleteImage($image->cloudinary_public_id);
                } catch (\Throwable) {
                    // Bỏ qua lỗi dọn file ngoài
                }
            } elseif (str_starts_with((string) $image->cloudinary_public_id, 'local/')) {
                Storage::disk('public')->delete(substr($image->cloudinary_public_id, 6));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{url?: string, bytes?: string, mime_type?: string, label: string}>
     */
    private function resolveCharacterReferenceImages(ProjectAsset $asset, array $data): array
    {
        $uploaded = $data['reference_image'] ?? null;
        if ($uploaded instanceof UploadedFile && $uploaded->isValid()) {
            $bytes = @file_get_contents($uploaded->getRealPath());
            if (is_string($bytes) && $bytes !== '') {
                return [[
                    'bytes' => $bytes,
                    'mime_type' => $uploaded->getMimeType() ?: 'image/jpeg',
                    'label' => $asset->name,
                ]];
            }
        }

        if (! empty($data['reference_image_id'])) {
            $refImage = $asset->images()->where('id', (int) $data['reference_image_id'])->first();
            if (! $refImage) {
                throw ValidationException::withMessages([
                    'reference_image_id' => ['Ảnh tham chiếu được chọn không thuộc nhân vật này.'],
                ]);
            }

            if (is_string($refImage->image_url) && trim($refImage->image_url) !== '') {
                return [[
                    'url' => trim($refImage->image_url),
                    'label' => $asset->name,
                ]];
            }
        }

        return [];
    }

    private function buildCharacterPrompt(
        Project $project,
        ProjectAsset $asset,
        ?string $customPrompt,
        bool $hasReference = false
    ): string {
        if (filled($customPrompt)) {
            return trim((string) $customPrompt);
        }

        $project->loadMissing(['visualStyle', 'context']);

        $appearance = trim((string) $asset->description);
        if ($appearance !== '' && $this->geminiService?->isConfigured()) {
            $appearance = $this->geminiService->translateVisualTextToEnglish(
                $appearance,
                "character appearance for '{$asset->name}'"
            );
        }

        $anchorTraitsEn = trim((string) ($asset->lock_metadata_json['anchor_traits_en'] ?? ''));
        if ($anchorTraitsEn !== '' && ! str_contains(strtolower($appearance), strtolower($anchorTraitsEn))) {
            $appearance = $appearance !== ''
                ? "{$anchorTraitsEn}, {$appearance}"
                : $anchorTraitsEn;
        }

        $visualStyle = trim((string) ($project->visualStyle?->style_prompt ?: ($project->visualStyle?->name ?? '')));
        $templateCode = $hasReference
            ? PromptTemplateService::CODE_CHARACTER_PORTRAIT_REFERENCE
            : PromptTemplateService::CODE_CHARACTER_PORTRAIT;

        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $rendered = $templateService->render($templateCode, [
            'name' => $asset->name,
            'appearance' => rtrim($appearance, '. '),
            'visual_style' => rtrim($visualStyle, '. '),
            'era' => trim((string) ($project->context?->era ?? '')),
            'costume' => trim((string) ($project->context?->costume ?? '')),
            'negative_prompt' => $this->resolveCharacterNegativePrompt($project, $hasReference),
        ]);

        return $rendered['prompt'];
    }

    private function resolveCharacterNegativePrompt(Project $project, bool $hasReference = false): string
    {
        $templateCode = $hasReference
            ? PromptTemplateService::CODE_CHARACTER_PORTRAIT_REFERENCE
            : PromptTemplateService::CODE_CHARACTER_PORTRAIT;
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $defaultGuard = $templateService->getNegativeGuard($templateCode);
        $custom = trim((string) ($project->context?->negative_prompt ?? ''));

        if ($custom === '') {
            return $defaultGuard;
        }

        return $defaultGuard !== '' ? "{$custom}, {$defaultGuard}" : $custom;
    }

    /**
     * @return array{url: string, public_id: string}
     */
    private function storeGeneratedImage(Project $project, ProjectAsset $asset, string $base64, string $mimeType): array
    {
        if ($this->cloudinaryService->isConfigured()) {
            return $this->cloudinaryService->uploadBase64Image(
                $base64,
                $mimeType,
                "storytoscene/projects/{$project->id}/characters/{$asset->id}"
            );
        }

        $ext = match ($mimeType) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        $relativePath = "character-images/project-{$project->id}/asset-{$asset->id}-".Str::uuid().".{$ext}";
        $binary = base64_decode($base64, true);
        Storage::disk('public')->put($relativePath, $binary !== false ? $binary : $base64);

        return [
            'url' => Storage::disk('public')->url($relativePath),
            'public_id' => 'local/'.$relativePath,
        ];
    }

    private function authorizeProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }

    private function authorizeAsset(User $user, Project $project, ProjectAsset $asset): void
    {
        $this->authorizeProject($user, $project);

        if ($asset->project_id !== $project->id) {
            throw new AuthorizationException('Nhân vật không thuộc dự án này.');
        }
    }
}

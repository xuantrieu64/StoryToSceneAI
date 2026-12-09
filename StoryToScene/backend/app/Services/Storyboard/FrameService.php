<?php

namespace App\Services\Storyboard;

use App\Models\Episode;
use App\Models\Project;
use App\Models\Shot;
use App\Models\ShotImageVariant;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\CloudflareImageService;
use App\Services\Media\CloudinaryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FrameService
{
    public function __construct(
        private CloudflareImageService $cloudflareImageService,
        private AiQuotaService $aiQuotaService,
        private CloudinaryService $cloudinaryService,
    ) {
    }

    public function generateFrames(
        User $user,
        Project $project,
        Episode $episode,
        array $shotNumbers,
        string $tier
    ): array {
        $this->authorizeEpisode($user, $project, $episode);

        /** @var Storyboard|null $storyboard */
        $storyboard = $episode->storyboard()
            ->with([
                'shots' => fn ($q) => $q->orderBy('order_index'),
                'shots.scene',
                'shots.assets.approvedImage',
            ])
            ->first();

        if (!$storyboard || $storyboard->shots->isEmpty()) {
            throw new \RuntimeException('Tập này chưa có bảng phân cảnh trong hệ thống. Vui lòng bấm “Lập bảng phân cảnh” trước khi tạo ảnh.');
        }

        $targets = empty($shotNumbers)
            ? $storyboard->shots->filter(fn (Shot $s) => $s->active_image_variant_id === null)->values()
            : $storyboard->shots->filter(fn (Shot $s) => in_array((int) $s->shot_number, $shotNumbers, true))->values();

        if ($targets->isEmpty()) {
            throw new \RuntimeException('Không tìm thấy cú máy phù hợp trong bảng phân cảnh của tập này. Vui lòng tải lại trang hoặc lập lại bảng phân cảnh.');
        }

        $quotaInfo = $this->aiQuotaService->ensureCanGenerateImage($user, $tier);
        $allowedCount = min($targets->count(), $quotaInfo['remaining']);
        $targetsToRun = $targets->take($allowedCount);

        $project->loadMissing(['visualStyle', 'context']);
        $generatedVariants = [];

        foreach ($targetsToRun as $shot) {
            /** @var Shot $shot */
            $referenceImageIds = $shot->assets
                ->filter(fn ($asset) => $asset->approved_image_id !== null)
                ->take(4)
                ->pluck('approved_image_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $promptUsed = $this->buildFramePrompt($project, $shot);
            $generated = $this->cloudflareImageService->generateImage($promptUsed, $tier);
            $stored = $this->storeFrameImage($project, $shot, $generated['base64'], $generated['mime_type']);

            $variant = DB::transaction(function () use ($user, $project, $shot, $stored, $promptUsed, $tier, $referenceImageIds) {
                $variant = ShotImageVariant::create([
                    'shot_id' => $shot->id,
                    'image_url' => $stored['url'],
                    'cloudinary_public_id' => $stored['public_id'],
                    'prompt_used' => $promptUsed,
                    'tier' => $tier,
                    'reference_image_ids_json' => $referenceImageIds,
                    'ai_job_id' => null,
                ]);

                $shot->update([
                    'active_image_variant_id' => $variant->id,
                ]);

                $this->aiQuotaService->consumeImageTurn($user, $tier, $project->id, [
                    'feature' => 'shot_frame',
                    'shot_id' => $shot->id,
                    'variant_id' => $variant->id,
                    'model' => config('services.cloudflare.image_model') ?: '@cf/black-forest-labs/flux-1-schnell',
                ]);

                return $variant;
            });

            $generatedVariants[] = $variant;
        }

        DB::table('activity_logs')->insert([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'action' => 'GENERATE_SHOT_FRAMES',
            'entity_name' => 'shot_image_variants',
            'entity_id' => (string) $storyboard->id,
            'meta_json' => json_encode([
                'episode_id' => $episode->id,
                'generated_count' => count($generatedVariants),
                'tier' => $tier,
            ]),
            'created_at' => now(),
        ]);

        $storyboard->refresh()->load([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets',
            'shots.activeImageVariant',
            'shots.activeAudio.voice',
        ]);

        return [
            'storyboard' => $storyboard,
            'variants' => collect($generatedVariants),
            'quota' => $this->aiQuotaService->formatImageQuotaSummary($user),
            'skipped_due_to_quota' => max(0, $targets->count() - $targetsToRun->count()),
        ];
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
        if (!$storyboard) {
            throw ValidationException::withMessages(['storyboard' => ['Tập này chưa có bảng phân cảnh.']]);
        }

        /** @var Shot|null $shot */
        $shot = $storyboard->shots()->where('shot_number', $shotNumber)->first();
        if (!$shot) {
            throw ValidationException::withMessages(['shot_number' => ["Không tìm thấy cú máy {$shotNumber}."]]);
        }

        $variant = $shot->imageVariants()->where('id', $variantId)->first();
        if (!$variant) {
            throw ValidationException::withMessages(['variant_id' => ['Biến thể khung hình không thuộc cú máy này.']]);
        }

        $shot->update(['active_image_variant_id' => $variant->id]);

        return $storyboard->fresh([
            'shots' => fn ($q) => $q->orderBy('order_index'),
            'shots.scene',
            'shots.assets',
            'shots.activeImageVariant',
            'shots.activeAudio.voice',
        ]);
    }

    private function buildFramePrompt(Project $project, Shot $shot): string
    {
        $parts = [];

        if ($shot->visual_prompt) {
            $parts[] = $shot->visual_prompt;
        } else {
            $parts[] = $shot->description;
        }

        if ($shot->scene?->title) {
            $parts[] = "Scene setting: {$shot->scene->title}.";
        }
        if ($shot->shot_size) {
            $parts[] = "Shot size: {$shot->shot_size}.";
        }
        if ($shot->camera_movement) {
            $parts[] = "Camera: {$shot->camera_movement}.";
        }

        $charDescriptions = $shot->assets
            ->take(4)
            ->map(fn ($asset) => "{$asset->name} ({$asset->description})")
            ->implode('; ');
        if ($charDescriptions !== '') {
            $parts[] = "Characters: {$charDescriptions}.";
        }

        if ($project->visualStyle?->style_prompt) {
            $parts[] = "Visual style: {$project->visualStyle->style_prompt}.";
        } elseif ($project->visualStyle?->name) {
            $parts[] = "Visual style: {$project->visualStyle->name}.";
        }

        if ($project->context?->era) {
            $parts[] = "Era: {$project->context->era}.";
        }
        if ($project->context?->place) {
            $parts[] = "Location: {$project->context->place}.";
        }
        if ($project->context?->negative_prompt) {
            $parts[] = "Avoid: {$project->context->negative_prompt}.";
        }

        $parts[] = "Aspect ratio {$project->aspect_ratio}, cinematic film still, no text or subtitles.";

        return implode(' ', $parts);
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

        $relativePath = "frame-images/project-{$project->id}/shot-{$shot->id}-" . Str::uuid() . ".{$ext}";
        $binary = base64_decode($base64, true);
        Storage::disk('public')->put($relativePath, $binary !== false ? $binary : $base64);

        return [
            'url' => Storage::disk('public')->url($relativePath),
            'public_id' => 'local/' . $relativePath,
        ];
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

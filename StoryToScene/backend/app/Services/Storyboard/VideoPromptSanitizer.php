<?php

namespace App\Services\Storyboard;

use App\Models\AiModel;
use App\Models\Project;
use App\Models\Shot;
use App\Models\Storyboard;
use App\Services\Ai\GeminiService;
use App\Services\Ai\PromptTemplateService;
use Illuminate\Support\Collection;

class VideoPromptSanitizer
{
    private const MAX_MOTION_PROMPT_CHARS = 700;

    public function __construct(
        private ?GeminiService $geminiService = null,
        private ?PromptTemplateService $promptTemplateService = null,
    ) {}

    public function mapCameraMovement(?string $cameraMovement): string
    {
        return match (trim((string) $cameraMovement)) {
            'Đẩy chậm vào' => 'Slow cinematic dolly in',
            'Kéo ra' => 'Slow cinematic pull back',
            'Nâng máy chậm' => 'Slow vertical crane up',
            'Lia máy' => 'Smooth slow horizontal pan',
            'Bám theo nhanh' => 'Fast dynamic tracking follow shot',
            'Máy cầm tay' => 'Gentle natural handheld sway',
            'Quay vọt' => 'Quick smooth horizontal pan',
            default => 'Static locked-off tripod shot',
        };
    }

    /**
     * Tính thời lượng mục tiêu thực tế của cú máy (Audio-First: tôn trọng độ dài thoại đã lồng tiếng nếu dài hơn shot).
     */
    public function resolveEffectiveShotSeconds(Shot $shot): float
    {
        $base = max(0.1, (float) $shot->duration_seconds);
        $audioDuration = (float) ($shot->activeAudio?->audio_duration_seconds ?? 0);

        if ($audioDuration > 0) {
            return max($base, $audioDuration + 0.5);
        }

        return $base;
    }

    /**
     * Tự động chọn độ dài clip phù hợp với năng lực model & thời lượng cú máy (Audio-First).
     */
    public function resolveClipDuration(float $shotDurationSeconds, ?AiModel $model = null): int
    {
        $config = is_array($model?->config_json) ? $model->config_json : [];
        $minDuration = max(1, (int) ($config['min_duration_seconds'] ?? 2));
        $maxDuration = max($minDuration, (int) ($config['max_duration_seconds'] ?? 15));

        if (! empty($config['exact_duration']) || empty($config['supported_durations'])) {
            $rounded = (int) ceil(max(0.1, $shotDurationSeconds));

            return max($minDuration, min($maxDuration, $rounded));
        }

        $supported = $config['supported_durations'];
        if (is_array($supported) && ! empty($supported)) {
            $sorted = array_values(array_unique(array_map('intval', $supported)));
            sort($sorted);
            foreach ($sorted as $candidate) {
                if ($shotDurationSeconds <= (float) $candidate) {
                    return $candidate;
                }
            }

            return (int) end($sorted);
        }

        $rounded = (int) ceil(max(0.1, $shotDurationSeconds));

        return max($minDuration, min($maxDuration, $rounded));
    }

    /**
     * Chuẩn hóa và làm sạch motion_prompt tiếng Anh trước khi gửi tới Video I2V API.
     */
    public function sanitizeMotionPrompt(Project $project, Shot $shot): string
    {
        $raw = trim((string) $shot->motion_prompt);

        if ($raw !== '' && $this->containsVietnameseDiacritics($raw) && $this->geminiService?->isConfigured()) {
            $raw = $this->geminiService->translateVisualTextToEnglish(
                $raw,
                "image-to-video camera & subject motion prompt for shot #{$shot->shot_number}"
            );
        }

        if ($raw === '' || $this->containsVietnameseDiacritics($raw)) {
            $desc = trim((string) $shot->description);
            if ($raw === '' && $desc !== '' && $this->geminiService?->isConfigured()) {
                $desc = $this->geminiService->translateVisualTextToEnglish(
                    $desc,
                    "subtle motion derived from scene description for shot #{$shot->shot_number}"
                );
            }
            if ($raw === '' && $desc !== '' && ! $this->containsVietnameseDiacritics($desc)) {
                $raw = $desc;
            } else {
                $raw = $this->buildDefaultEnglishMotion($shot);
            }
        }

        $sanitized = $this->downgradeRiskyMotionTerms($raw);
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);

        $hasCharacter = $shot->assets->contains(fn ($asset) => ($asset->asset_type ?: 'character') === 'character')
            || $shot->dialogue_kind === 'dialogue';
        $lowerSanitized = mb_strtolower($sanitized, 'UTF-8');

        // Đảm bảo cú máy hội thoại luôn có cử động môi, ánh mắt & sắc thái biểu cảm tương tác khi nói
        if ($shot->dialogue_kind === 'dialogue') {
            $deliveryEn = $this->mapDeliveryToEnglishExpression((string) ($shot->delivery ?? ''));
            if ($deliveryEn !== '' && ! str_contains($lowerSanitized, $deliveryEn)) {
                $sanitized = rtrim($sanitized, ". \t\n\r\0\x0B").", {$deliveryEn}";
                $lowerSanitized = mb_strtolower($sanitized, 'UTF-8');
            }
            if (! str_contains($lowerSanitized, 'lip')
                && ! str_contains($lowerSanitized, 'speaking')
                && ! str_contains($lowerSanitized, 'mouth')) {
                $sanitized = rtrim($sanitized, ". \t\n\r\0\x0B")
                    .', speaker immediately opens mouth speaking from frame 1 with clear expressive lip, jaw, and attentive eye engagement';
                $lowerSanitized = mb_strtolower($sanitized, 'UTF-8');
            }
        }

        // Khóa không để AI I2V tự sinh thêm người đi lại trên các cú máy phong cảnh/đạo cụ không có nhân vật
        if (! $hasCharacter
            && ! str_contains($lowerSanitized, 'no people')
            && ! str_contains($lowerSanitized, 'no character')
            && ! str_contains($lowerSanitized, 'uninhabited')) {
            $sanitized = rtrim($sanitized, ". \t\n\r\0\x0B").', uninhabited environment, no people entering frame';
            $lowerSanitized = mb_strtolower($sanitized, 'UTF-8');
        }

        $mappedCamera = $this->mapCameraMovement($shot->camera_movement);
        $hasCamera = str_contains($lowerSanitized, 'camera:')
            || str_contains($lowerSanitized, mb_strtolower($mappedCamera, 'UTF-8'));
        $cameraInstruction = $hasCamera ? '' : $mappedCamera;

        $hasAvoid = str_contains($lowerSanitized, 'avoid:');
        $avoidClause = '';
        if (! $hasAvoid) {
            $defaultGuard = $templateService->getNegativeGuard(PromptTemplateService::CODE_VIDEO_MOTION_WRAPPER);
            $negative = trim((string) ($project->context?->negative_prompt ?? ''));
            if ($negative !== '' && $this->containsVietnameseDiacritics($negative) && $this->geminiService?->isConfigured()) {
                $negative = $this->geminiService->translateVisualTextToEnglish(
                    $negative,
                    "negative items to avoid in video motion for project '{$project->title}'"
                );
            }
            if ($negative !== '' && $this->containsVietnameseDiacritics($negative)) {
                $negative = '';
            }

            $avoidClause = PromptTemplateService::dedupeCommaList($negative, $defaultGuard);
        }

        $motionBody = rtrim($sanitized, ". \t\n\r\0\x0B");
        if ($motionBody !== '' && ! str_ends_with($motionBody, '.')) {
            $motionBody .= '.';
        }

        $rendered = $templateService->render(PromptTemplateService::CODE_VIDEO_MOTION_WRAPPER, [
            'motion_body' => $motionBody,
            'camera_instruction' => $cameraInstruction,
            'negative_prompt' => $avoidClause,
        ]);
        $candidate = $rendered['prompt'];

        if (mb_strlen($candidate, 'UTF-8') <= self::MAX_MOTION_PROMPT_CHARS) {
            return $candidate;
        }

        return rtrim(mb_substr($candidate, 0, self::MAX_MOTION_PROMPT_CHARS - 3, 'UTF-8')).'...';
    }

    /**
     * Thu thập danh sách ảnh tham chiếu nhân vật/đạo cụ đã duyệt gắn với cú máy.
     *
     * @return array<int, array{asset_id: int, image_id: int, url: string, label: string}>
     */
    public function resolveShotCharacterReferences(Shot $shot): array
    {
        if (! $shot->relationLoaded('assets')) {
            $shot->load('assets.approvedImage');
        }

        $refs = [];
        foreach ($shot->assets->sortBy('id') as $asset) {
            $img = $asset->approvedImage;
            if ($img === null || trim((string) $img->image_url) === '') {
                continue;
            }
            $refs[] = [
                'asset_id' => (int) $asset->id,
                'image_id' => (int) $img->id,
                'url' => trim((string) $img->image_url),
                'label' => trim((string) $asset->name),
            ];
        }

        return array_slice($refs, 0, 5);
    }

    /**
     * @param  array<int, array{asset_id: int, image_id: int, url: string, label: string}>  $references
     */
    public function buildReferenceSignature(array $references): string
    {
        if (empty($references)) {
            return '';
        }

        return implode(',', array_map(
            static fn (array $r): string => "{$r['asset_id']}:{$r['image_id']}",
            $references
        ));
    }

    public function computeClipKey(
        int $sourceImageVariantId,
        string $sanitizedMotionPrompt,
        int $clipDuration,
        string $modelCode = 'heygen-v2',
        ?int $activeAudioId = null,
        string $referenceSignature = ''
    ): string {
        $audioPart = $activeAudioId !== null ? (string) $activeAudioId : 'no_audio';
        $refPart = $referenceSignature !== '' ? "|{$referenceSignature}" : '';

        return hash('sha256', "{$sourceImageVariantId}|{$sanitizedMotionPrompt}|{$clipDuration}|{$modelCode}|{$audioPart}{$refPart}");
    }

    public function shouldUseLipSync(Shot $shot, ?AiModel $model = null): bool
    {
        if ($model !== null && ! (bool) ($model->config_json['supports_lip_sync'] ?? false)) {
            return false;
        }

        $shotSize = trim((string) $shot->shot_size);
        $supportsFaceFraming = in_array($shotSize, ['Cận cảnh', 'Trung cảnh', 'Trung cận động'], true);

        return $shot->dialogue_kind === 'dialogue'
            && $supportsFaceFraming
            && $shot->activeAudio !== null
            && trim((string) $shot->activeAudio->audio_url) !== '';
    }

    /**
     * Bộ lọc bảo vệ Credit trước khi gọi AI Video (Pre-Flight Gate).
     *
     * @param  Collection<int, Shot>  $targets
     * @return array{
     *   eligible: Collection<int, array{shot: Shot, motion_prompt: string, duration_seconds: int, clip_key: string, lip_sync: bool}>,
     *   skipped_missing_frame: array<int, int>,
     *   skipped_up_to_date: array<int, int>,
     *   warnings: array<int, string>
     * }
     */
    public function runPreFlightCheck(
        Project $project,
        Storyboard $storyboard,
        Collection $targets,
        bool $isExplicitShotSelection,
        string $modelCode = 'heygen-v2',
        ?AiModel $model = null
    ): array {
        $eligible = collect();
        $skippedMissingFrame = [];
        $skippedUpToDate = [];
        $warnings = [];
        $maxModelDuration = (int) ($model?->config_json['max_duration_seconds'] ?? 15);

        foreach ($targets as $shot) {
            /** @var Shot $shot */
            if ($shot->active_image_variant_id === null || $shot->activeImageVariant === null) {
                $skippedMissingFrame[] = (int) $shot->shot_number;

                continue;
            }

            if (trim((string) $shot->dialogue_text) !== '' && $shot->active_audio_id === null) {
                $warnings[] = "Cú máy {$shot->shot_number} có lời thoại nhưng chưa tạo giọng đọc (Bước 7); nên tạo giọng trước để khớp thời lượng video.";
            }

            $effectiveSeconds = $this->resolveEffectiveShotSeconds($shot);
            if ($effectiveSeconds > (float) $maxModelDuration) {
                $warnings[] = "Cú máy {$shot->shot_number} dài {$shot->duration_seconds}s vượt giới hạn {$maxModelDuration}s của model {$modelCode}; khi ghép thành phẩm hệ thống sẽ giữ thêm khung hình hoặc bạn có thể chọn JSON2Video Economy cho cú máy này.";
            }

            $clipDuration = $this->resolveClipDuration($effectiveSeconds, $model);
            $sanitizedPrompt = $this->sanitizeMotionPrompt($project, $shot);
            $lipSync = $this->shouldUseLipSync($shot, $model);
            $references = $this->resolveShotCharacterReferences($shot);
            $referenceSignature = $this->buildReferenceSignature($references);
            $clipKey = $this->computeClipKey(
                (int) $shot->active_image_variant_id,
                $sanitizedPrompt,
                $clipDuration,
                $modelCode,
                $lipSync ? $shot->active_audio_id : null,
                $referenceSignature
            );

            if (
                ! $isExplicitShotSelection
                && $shot->activeVideoVariant !== null
                && $shot->activeVideoVariant->clip_key === $clipKey
            ) {
                $skippedUpToDate[] = (int) $shot->shot_number;

                continue;
            }

            $eligible->push([
                'shot' => $shot,
                'motion_prompt' => $sanitizedPrompt,
                'duration_seconds' => $clipDuration,
                'clip_key' => $clipKey,
                'lip_sync' => $lipSync,
            ]);
        }

        return [
            'eligible' => $eligible,
            'skipped_missing_frame' => $skippedMissingFrame,
            'skipped_up_to_date' => $skippedUpToDate,
            'warnings' => $warnings,
        ];
    }

    private function buildDefaultEnglishMotion(Shot $shot): string
    {
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $code = match ($shot->dialogue_kind) {
            'narration' => PromptTemplateService::CODE_VIDEO_MOTION_NARRATION,
            'dialogue' => PromptTemplateService::CODE_VIDEO_MOTION_DIALOGUE,
            default => PromptTemplateService::CODE_VIDEO_MOTION_ACTION,
        };

        return $templateService->render($code)['prompt'];
    }

    private function mapDeliveryToEnglishExpression(string $delivery): string
    {
        $clean = mb_strtolower(trim($delivery), 'UTF-8');
        if ($clean === '') {
            return '';
        }

        if (str_contains($clean, 'mỉa mai') || str_contains($clean, 'cà khịa') || str_contains($clean, 'cười khẩy') || str_contains($clean, 'cười đểu')) {
            return 'smug sarcastic smirk and sharp expressive eyebrows';
        }
        if (str_contains($clean, 'giận') || str_contains($clean, 'quát') || str_contains($clean, 'gằn') || str_contains($clean, 'tức')) {
            return 'intense angry furrowed brows and forceful emphatic head movement';
        }
        if (str_contains($clean, 'hốt hoảng') || str_contains($clean, 'giật mình') || str_contains($clean, 'ngạc nhiên')) {
            return 'startled wide-eyed reaction turning toward sound source';
        }
        if (str_contains($clean, 'nghẹn') || str_contains($clean, 'buồn') || str_contains($clean, 'khẽ')) {
            return 'soft vulnerable emotional gaze and gentle head tilt';
        }

        return '';
    }

    private function downgradeRiskyMotionTerms(string $prompt): string
    {
        $replacements = [
            '/\bfast\s+whip\s+pan\b/i' => 'smooth slow horizontal pan',
            '/\bwhip\s+pan\b/i' => 'smooth pan',
            '/\brapid\s+spin\b/i' => 'gentle camera arc',
            '/\b360\s+spin\b/i' => 'gentle camera arc',
            '/\bshaky\s+cam(?:era)?\b/i' => 'gentle natural handheld sway',
            '/\bviolent\s+shake\b/i' => 'subtle handheld sway',
            '/\bfast\s+zoom\b/i' => 'slow cinematic dolly in',
            '/\bcrazy\s+motion\b/i' => 'smooth steady motion',
        ];

        return (string) preg_replace(array_keys($replacements), array_values($replacements), $prompt);
    }

    private function containsVietnameseDiacritics(string $text): bool
    {
        return (bool) preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $text);
    }
}

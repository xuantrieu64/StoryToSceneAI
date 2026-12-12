<?php

namespace App\Services\Storyboard;

use App\Models\Project;
use App\Models\Shot;
use App\Models\Storyboard;
use Illuminate\Support\Collection;

class VideoPromptSanitizer
{
    private const MAX_MOTION_PROMPT_CHARS = 450;

    private const DEFAULT_NEGATIVE_GUARD = 'deformed hands, extra fingers, distorted face, morphing, flickering';

    public function mapCameraMovement(?string $cameraMovement): string
    {
        return match (trim((string) $cameraMovement)) {
            'Đẩy chậm vào' => 'Slow cinematic dolly in',
            'Kéo ra' => 'Slow cinematic pull back',
            'Lia máy' => 'Smooth slow horizontal pan',
            'Máy cầm tay' => 'Gentle natural handheld sway',
            default => 'Static locked-off tripod shot',
        };
    }

    /**
     * Tự động chọn độ dài clip phù hợp với thời lượng thoại/cú máy (Audio-First: 5s / 10s / 15s).
     */
    public function resolveClipDuration(float $shotDurationSeconds): int
    {
        if ($shotDurationSeconds <= 5.0) {
            return 5;
        }

        if ($shotDurationSeconds <= 10.0) {
            return 10;
        }

        return 15;
    }

    /**
     * Chuẩn hóa và làm sạch motion_prompt tiếng Anh trước khi gửi tới Video I2V API.
     */
    public function sanitizeMotionPrompt(Project $project, Shot $shot): string
    {
        $raw = trim((string) $shot->motion_prompt);

        if ($raw === '' || $this->containsVietnameseDiacritics($raw)) {
            $desc = trim((string) $shot->description);
            if ($raw === '' && $desc !== '' && !$this->containsVietnameseDiacritics($desc)) {
                $raw = $desc;
            } else {
                $raw = $this->buildDefaultEnglishMotion($shot);
            }
        }

        $sanitized = $this->downgradeRiskyMotionTerms($raw);

        $cameraInstruction = $this->mapCameraMovement($shot->camera_movement);
        if (!str_contains(strtolower($sanitized), strtolower($cameraInstruction)) && !str_contains(strtolower($sanitized), 'camera:')) {
            $sanitized = rtrim($sanitized, ". \t\n\r\0\x0B") . ". Camera: {$cameraInstruction}.";
        }

        $negative = trim((string) ($project->context?->negative_prompt ?? ''));
        $avoidClause = $negative !== ''
            ? "{$negative}, " . self::DEFAULT_NEGATIVE_GUARD
            : self::DEFAULT_NEGATIVE_GUARD;

        if (!str_contains(strtolower($sanitized), 'avoid:')) {
            $candidate = rtrim($sanitized, ' ') . " Avoid: {$avoidClause}.";
        } else {
            $candidate = $sanitized;
        }

        if (mb_strlen($candidate, 'UTF-8') <= self::MAX_MOTION_PROMPT_CHARS) {
            return $candidate;
        }

        return rtrim(mb_substr($candidate, 0, self::MAX_MOTION_PROMPT_CHARS - 3, 'UTF-8')) . '...';
    }

    public function computeClipKey(
        int $sourceImageVariantId,
        string $sanitizedMotionPrompt,
        int $clipDuration,
        string $modelCode = 'heygen-v2'
    ): string {
        return hash('sha256', "{$sourceImageVariantId}|{$sanitizedMotionPrompt}|{$clipDuration}|{$modelCode}");
    }

    public function shouldUseLipSync(Shot $shot): bool
    {
        return $shot->dialogue_kind === 'dialogue'
            && trim((string) $shot->shot_size) === 'Cận cảnh'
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
        string $modelCode = 'heygen-v2'
    ): array {
        $eligible = collect();
        $skippedMissingFrame = [];
        $skippedUpToDate = [];
        $warnings = [];

        foreach ($targets as $shot) {
            /** @var Shot $shot */
            if ($shot->active_image_variant_id === null || $shot->activeImageVariant === null) {
                $skippedMissingFrame[] = (int) $shot->shot_number;
                continue;
            }

            if (trim((string) $shot->dialogue_text) !== '' && $shot->active_audio_id === null) {
                $warnings[] = "Cú máy {$shot->shot_number} có lời thoại nhưng chưa tạo giọng đọc (Bước 7); nên tạo giọng trước để khớp thời lượng video.";
            }

            $clipDuration = $this->resolveClipDuration((float) $shot->duration_seconds);
            $sanitizedPrompt = $this->sanitizeMotionPrompt($project, $shot);
            $clipKey = $this->computeClipKey(
                (int) $shot->active_image_variant_id,
                $sanitizedPrompt,
                $clipDuration,
                $modelCode
            );

            if (
                !$isExplicitShotSelection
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
                'lip_sync' => $this->shouldUseLipSync($shot),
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
        if ($shot->dialogue_kind === 'narration') {
            return 'Atmospheric ambient motion, characters maintain calm posture without lip movement, subtle breathing and gentle environmental physics';
        }

        if ($shot->dialogue_kind === 'dialogue') {
            return 'Natural subtle facial expression and eye movement while speaking, gentle breathing, steady posture, soft ambient motion';
        }

        return 'Smooth continuous single-subject motion matching the keyframe pose, subtle breathing and natural environmental physics';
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

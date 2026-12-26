<?php

namespace App\Services\Ai\Contracts;

interface VideoProviderDriverInterface
{
    public function isConfigured(): bool;

    /**
     * Tạo 1 clip video MP4 từ ảnh khung hình Bước 6 + motion prompt (+ ảnh tham chiếu nhân vật nếu có).
     *
     * @param  array<int, array{url: string, label?: string}>  $referenceImages
     * @return array{
     *   video_bytes: string,
     *   mime_type: string,
     *   extension: string,
     *   duration_seconds: float,
     *   external_video_id: string,
     *   source_video_url: string
     * }
     */
    public function generateShotVideo(
        string $sourceImageUrl,
        string $motionPrompt,
        int $durationSeconds = 5,
        string $aspectRatio = '16:9',
        ?string $audioUrl = null,
        bool $lipSync = false,
        ?string $cameraMovement = null,
        array $referenceImages = []
    ): array;
}

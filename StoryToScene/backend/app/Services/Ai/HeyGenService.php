<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\VideoProviderDriverInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HeyGenService implements VideoProviderDriverInterface
{
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * Gọi HeyGen Image-to-Video API để tạo clip MP4 từ ảnh khung hình đã duyệt + motion_prompt.
     *
     * @return array{video_bytes: string, mime_type: string, extension: string, duration_seconds: float, external_video_id: string, source_video_url: string}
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
    ): array {
        $apiKey = $this->requireApiKey();
        $baseUrl = $this->baseUrl();

        [$width, $height] = match ($aspectRatio) {
            '9:16' => [720, 1280],
            '1:1' => [1080, 1080],
            default => [1280, 720],
        };

        $payload = [
            'image_url' => $sourceImageUrl,
            'prompt' => $motionPrompt,
            'duration' => $durationSeconds,
            'dimension' => [
                'width' => $width,
                'height' => $height,
            ],
            'lip_sync' => $lipSync,
        ];

        if ($lipSync && $audioUrl !== null && trim($audioUrl) !== '') {
            $payload['audio_url'] = $audioUrl;
        }

        $submitResponse = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $submitResponse = Http::withHeaders([
                'X-Api-Key' => $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout(45)
                ->post("{$baseUrl}/v2/video/generate", $payload);

            if ($submitResponse->status() === 429 && $attempt < 3) {
                $retryAfter = (int) ($submitResponse->header('Retry-After') ?: 3);
                sleep(max(1, min(10, $retryAfter)));

                continue;
            }

            break;
        }

        if ($submitResponse === null || ! $submitResponse->successful()) {
            $status = $submitResponse ? $submitResponse->status() : 500;
            $message = $submitResponse?->json('error.message')
                ?? $submitResponse?->json('message')
                ?? ($submitResponse ? $submitResponse->body() : '');
            throw new RuntimeException("HeyGen Video lỗi ({$status}): {$message}");
        }

        $videoId = trim((string) ($submitResponse->json('data.video_id') ?? $submitResponse->json('video_id') ?? ''));
        if ($videoId === '') {
            throw new RuntimeException('HeyGen không trả về video_id cho tác vụ tạo video.');
        }

        $videoUrl = $this->pollResult($baseUrl, $apiKey, $videoId);

        $videoResponse = Http::timeout(120)->get($videoUrl);
        if (! $videoResponse->successful() || $videoResponse->body() === '') {
            throw new RuntimeException('Không thể tải file video MP4 từ HeyGen về hệ thống.');
        }

        return [
            'video_bytes' => $videoResponse->body(),
            'mime_type' => 'video/mp4',
            'extension' => 'mp4',
            'duration_seconds' => (float) $durationSeconds,
            'external_video_id' => $videoId,
            'source_video_url' => $videoUrl,
        ];
    }

    private function pollResult(string $baseUrl, string $apiKey, string $videoId): string
    {
        $maxAttempts = 60; // tối đa ~180 giây

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = Http::withHeaders([
                'X-Api-Key' => $apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout(30)
                ->get("{$baseUrl}/v1/video_status.get", ['video_id' => $videoId]);

            if (! $response->successful()) {
                if ($response->status() === 429 && $attempt < $maxAttempts) {
                    $retryAfter = (int) ($response->header('Retry-After') ?: 3);
                    sleep(max(1, min(10, $retryAfter)));

                    continue;
                }
                $message = $response->json('error.message') ?? $response->json('message') ?? $response->body();
                throw new RuntimeException("HeyGen Video lỗi ({$response->status()}): {$message}");
            }

            $status = strtolower((string) ($response->json('data.status') ?? $response->json('status') ?? ''));

            if ($status === 'completed') {
                $videoUrl = trim((string) ($response->json('data.video_url') ?? $response->json('video_url') ?? ''));
                if ($videoUrl === '') {
                    throw new RuntimeException('HeyGen hoàn tất nhưng không trả về video_url.');
                }

                return $videoUrl;
            }

            if ($status === 'failed') {
                $err = (string) ($response->json('data.error.message') ?? $response->json('data.error') ?? $response->json('error') ?? 'Tạo video thất bại.');
                throw new RuntimeException("HeyGen Video thất bại: {$err}");
            }

            sleep(3);
        }

        throw new RuntimeException('HeyGen Video xử lý quá thời gian chờ. Vui lòng thử lại.');
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.heygen.base_url', 'https://api.heygen.com'), '/');
    }

    private function apiKey(): string
    {
        return trim((string) config('services.heygen.api_key'));
    }

    private function requireApiKey(): string
    {
        $key = $this->apiKey();
        if ($key === '') {
            throw new RuntimeException('HeyGen API key chưa được cấu hình trong .env (HEYGEN_API_KEY).');
        }

        return $key;
    }
}

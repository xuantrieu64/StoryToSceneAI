<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\VideoProviderDriverInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Json2VideoService implements VideoProviderDriverInterface
{
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * Tạo 1 clip chuyển động Economy (Ken Burns zoom/pan từ ảnh khung hình Bước 6) qua JSON2Video v2.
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
        $this->assertPublicAssetUrl($sourceImageUrl);

        $canvas = $this->resolveCanvas($aspectRatio, '720p');
        $motionElement = $this->buildImageMotionElement(
            $sourceImageUrl,
            max(2, $durationSeconds),
            $cameraMovement,
            $motionPrompt
        );

        $moviePayload = array_merge($canvas, [
            'quality' => 'medium',
            'scenes' => [
                [
                    'duration' => max(2, $durationSeconds),
                    'elements' => [$motionElement],
                ],
            ],
        ]);

        $projectId = $this->submitMovie($moviePayload);
        $movie = $this->pollMovieUntilDone($projectId);

        $videoUrl = (string) ($movie['url'] ?? '');
        if ($videoUrl === '') {
            throw new RuntimeException('JSON2Video hoàn tất nhưng không trả về URL file MP4.');
        }

        $videoBytes = $this->downloadMovieBytes($videoUrl);

        return [
            'video_bytes' => $videoBytes,
            'mime_type' => 'video/mp4',
            'extension' => 'mp4',
            'duration_seconds' => (float) ($movie['duration'] ?? $durationSeconds),
            'external_video_id' => $projectId,
            'source_video_url' => $videoUrl,
        ];
    }

    /**
     * Gửi manifest dựng phim hoàn chỉnh sang JSON2Video v2 (`POST /movies`).
     *
     * @param  array<string, mixed>  $manifest
     */
    public function submitMovie(array $manifest): string
    {
        $apiKey = $this->requireApiKey();
        $baseUrl = $this->baseUrl();

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])
            ->timeout(45)
            ->post("{$baseUrl}/movies", $manifest);

        if ($response->failed()) {
            $message = $response->json('message')
                ?? $response->json('error')
                ?? $response->body();
            throw new RuntimeException("JSON2Video lỗi ({$response->status()}): {$message}");
        }

        $projectId = trim((string) ($response->json('project') ?? $response->json('id') ?? ''));
        if ($projectId === '') {
            throw new RuntimeException('JSON2Video không trả về mã project render.');
        }

        return $projectId;
    }

    /**
     * Kiểm tra trạng thái 1 project JSON2Video (`GET /movies?project=...`).
     *
     * @return array{status: string, url: string|null, duration: float|null, message: string|null, raw: array<string, mixed>}
     */
    public function fetchMovieStatus(string $projectId): array
    {
        $apiKey = $this->requireApiKey();
        $baseUrl = $this->baseUrl();

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'Accept' => 'application/json',
        ])
            ->timeout(30)
            ->get("{$baseUrl}/movies", ['project' => $projectId]);

        if ($response->failed()) {
            throw new RuntimeException("Lỗi kiểm tra tiến trình JSON2Video ({$response->status()}): {$response->body()}");
        }

        $movie = $response->json('movie');
        if (! is_array($movie)) {
            $movie = $response->json() ?? [];
        }

        return [
            'status' => strtolower((string) ($movie['status'] ?? 'running')),
            'url' => is_string($movie['url'] ?? null) ? $movie['url'] : null,
            'duration' => isset($movie['duration']) ? (float) $movie['duration'] : null,
            'message' => is_string($movie['message'] ?? null) ? $movie['message'] : null,
            'raw' => $movie,
        ];
    }

    /**
     * Poll kết quả JSON2Video cho tới khi done hoặc error.
     *
     * @param  callable(int, array<string, mixed>): void|null  $onTick
     * @return array{status: string, url: string|null, duration: float|null, message: string|null, raw: array<string, mixed>}
     */
    public function pollMovieUntilDone(string $projectId, ?callable $onTick = null): array
    {
        $maxPolls = 120; // ~6 phút

        for ($poll = 1; $poll <= $maxPolls; $poll++) {
            $status = $this->fetchMovieStatus($projectId);

            if ($onTick !== null) {
                $progress = $status['status'] === 'done'
                    ? 95
                    : min(90, 15 + (int) floor(($poll / $maxPolls) * 75));
                $onTick($progress, $status);
            }

            if ($status['status'] === 'done') {
                return $status;
            }

            if ($status['status'] === 'error') {
                $reason = $status['message'] ?: 'JSON2Video render thất bại.';
                throw new RuntimeException("JSON2Video render lỗi: {$reason}");
            }

            sleep(3);
        }

        throw new RuntimeException('JSON2Video xử lý quá thời gian chờ. Vui lòng thử lại sau ít phút.');
    }

    public function downloadMovieBytes(string $url): string
    {
        $response = Http::timeout(180)->get($url);
        if (! $response->successful() || $response->body() === '') {
            throw new RuntimeException('Không thể tải file video MP4 từ JSON2Video về hệ thống.');
        }

        return $response->body();
    }

    /**
     * Chuyển đổi tỷ lệ khung hình & độ phân giải sang kích thước JSON2Video v2.
     *
     * @return array{resolution: string, width?: int, height?: int}
     */
    public function resolveCanvas(string $aspectRatio, string $resolution = '720p'): array
    {
        $is1080 = strtolower(trim($resolution)) === '1080p';

        return match (trim($aspectRatio)) {
            '9:16' => [
                'resolution' => 'custom',
                'width' => $is1080 ? 1080 : 720,
                'height' => $is1080 ? 1920 : 1280,
            ],
            '1:1' => [
                'resolution' => 'custom',
                'width' => $is1080 ? 1080 : 720,
                'height' => $is1080 ? 1080 : 720,
            ],
            default => [
                'resolution' => $is1080 ? 'full-hd' : 'hd',
            ],
        };
    }

    /**
     * Ánh xạ chuyển động camera sang thuộc tính zoom/pan của JSON2Video v2.
     *
     * @return array<string, mixed>
     */
    public function buildImageMotionElement(
        string $imageUrl,
        int $durationSeconds,
        ?string $cameraMovement,
        string $motionPrompt = ''
    ): array {
        $element = [
            'type' => 'image',
            'src' => $imageUrl,
            'resize' => 'cover',
            'duration' => max(1, $durationSeconds),
        ];

        $camera = mb_strtolower(trim((string) $cameraMovement));
        $promptLower = strtolower($motionPrompt);

        if (str_contains($camera, 'đẩy') || str_contains($promptLower, 'dolly in') || str_contains($promptLower, 'zoom in')) {
            $element['zoom'] = 3;
        } elseif (str_contains($camera, 'kéo') || str_contains($promptLower, 'pull back') || str_contains($promptLower, 'zoom out')) {
            $element['zoom'] = -3;
        } elseif (str_contains($camera, 'nâng') || str_contains($promptLower, 'crane up') || str_contains($promptLower, 'tilt up')) {
            $element['zoom'] = 1;
            $element['pan'] = 'top';
            $element['pan-distance'] = 0.1;
            $element['pan-crop'] = true;
        } elseif (str_contains($camera, 'bám theo') || str_contains($camera, 'quay vọt') || str_contains($promptLower, 'tracking') || str_contains($promptLower, 'whip')) {
            $element['zoom'] = 2;
            $element['pan'] = 'right';
            $element['pan-distance'] = 0.15;
            $element['pan-crop'] = true;
        } elseif (str_contains($camera, 'lia') || str_contains($promptLower, 'pan')) {
            $element['pan'] = 'right';
            $element['pan-distance'] = 0.1;
            $element['pan-crop'] = true;
        } elseif (str_contains($camera, 'cầm tay') || str_contains($promptLower, 'handheld')) {
            $element['zoom'] = 2;
            $element['pan'] = 'top';
            $element['pan-crop'] = true;
        } else {
            $element['zoom'] = 1;
        }

        return $element;
    }

    public function assertPublicAssetUrl(string $url): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', 'nginx', 'web'], true)) {
            throw new RuntimeException(
                'JSON2Video chạy trên cloud nên không truy cập được URL nội bộ (localhost). Vui lòng cấu hình Cloudinary hoặc APP_URL công khai.'
            );
        }
    }

    private function apiKey(): string
    {
        return trim((string) config('services.json2video.key', ''));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.json2video.base_url', 'https://api.json2video.com/v2'), '/');
    }

    private function requireApiKey(): string
    {
        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            throw new RuntimeException('Chưa cấu hình JSON2VIDEO_API_KEY trong backend.');
        }

        return $apiKey;
    }
}

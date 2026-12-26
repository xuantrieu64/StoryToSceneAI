<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\VideoProviderDriverInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class KieService implements VideoProviderDriverInterface
{
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * Tạo ảnh qua Kie.ai (`nano-banana-3`) hỗ trợ ảnh tham chiếu, aspect_ratio và resolution 1K/2K.
     *
     * @param  array{
     *   aspect_ratio?: string,
     *   negative_prompt?: string,
     *   reference_image_urls?: array<int, string>,
     *   reference_images?: array<int, array{url?: string, data_url?: string, bytes?: string, mime_type?: string, label?: string}>
     * }  $options
     * @return array{base64: string, mime_type: string}
     */
    public function generateImage(string $prompt, string $tier = 'standard', array $options = []): array
    {
        $apiKey = $this->requireApiKey();
        $model = trim((string) (($options['model_code'] ?? null) ?: config('services.kie.image_model', 'nano-banana-3'))) ?: 'nano-banana-3';
        $resolution = $tier === 'premium'
            ? (string) config('services.kie.image_resolution_premium', '2K')
            : (string) config('services.kie.image_resolution_standard', '1K');
        $aspectRatio = $this->normalizeAspectRatio((string) ($options['aspect_ratio'] ?? '16:9'));
        $negativePrompt = trim((string) ($options['negative_prompt'] ?? ''));

        $finalPrompt = trim($prompt);
        if ($negativePrompt !== '' && ! str_contains(strtolower($finalPrompt), 'avoid:')) {
            $finalPrompt = rtrim($finalPrompt, '. ').". Avoid: {$negativePrompt}.";
        }

        $imageInputs = $this->resolveReferencePublicUrls($options);

        $taskId = $this->createTask($apiKey, [
            'model' => $model,
            'input' => [
                'prompt' => $finalPrompt,
                'image_input' => $imageInputs,
                'aspect_ratio' => $aspectRatio,
                'resolution' => $resolution,
                'background' => 'auto',
            ],
        ]);

        $resultUrl = $this->pollTaskUntilSuccess($apiKey, $taskId, maxPolls: 60, sleepSeconds: 3);
        $downloaded = $this->downloadAsset($resultUrl, 'image/png');

        return [
            'base64' => base64_encode($downloaded['bytes']),
            'mime_type' => $downloaded['mime_type'],
        ];
    }

    /**
     * Tạo clip I2V từ ảnh khung hình Bước 6 qua Kie.ai (`google/gemini-omni-flash-1-2` - 360p test).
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
        $model = trim((string) config('services.kie.video_model', 'google/gemini-omni-flash-1-2')) ?: 'google/gemini-omni-flash-1-2';
        $resolution = strtolower(trim((string) config('services.kie.video_resolution', '360p'))) ?: '360p';
        $duration = max(3, min(15, $durationSeconds));
        $firstFrameUrl = $this->ensurePublicAssetUrl($apiKey, ['url' => $sourceImageUrl]);

        if ($firstFrameUrl === null) {
            throw new RuntimeException('Không đọc được ảnh khung hình Bước 6 để gửi sang Kie.ai.');
        }

        $refUrls = [];
        $refLabels = [];
        foreach (array_slice($referenceImages, 0, 5) as $ref) {
            if (! is_array($ref)) {
                continue;
            }
            $publicRef = $this->ensurePublicAssetUrl($apiKey, $ref);
            if ($publicRef !== null && $publicRef !== $firstFrameUrl && ! in_array($publicRef, $refUrls, true)) {
                $refUrls[] = $publicRef;
                $label = trim((string) ($ref['label'] ?? ''));
                if ($label !== '') {
                    $refLabels[] = $label;
                }
            }
        }

        $inputPayload = [
            'prompt' => trim($motionPrompt),
            'duration' => $duration,
            'resolution' => $resolution,
            'aspect_ratio' => $this->normalizeAspectRatio($aspectRatio),
        ];

        if (! empty($refUrls)) {
            // Mode A (`image_urls` <= 6): gửi kèm cả ảnh khung hình đầu + ảnh tham chiếu nhân vật
            $labelsClause = ! empty($refLabels) ? ' ('.implode(', ', array_unique($refLabels)).')' : '';
            $inputPayload['prompt'] = 'Use image 1 as the starting scene composition and framing. Strictly preserve the exact face, hairstyle, and outfit of the character reference image(s)'.$labelsClause.'. '.$inputPayload['prompt'];
            $inputPayload['image_urls'] = array_slice(array_merge([$firstFrameUrl], $refUrls), 0, 6);
        } else {
            // Mode B: chỉ có 1 ảnh khung hình Bước 6 làm first_frame_url
            $inputPayload['first_frame_url'] = $firstFrameUrl;
        }

        $taskId = $this->createTask($apiKey, [
            'model' => $model,
            'input' => $inputPayload,
        ]);

        $videoUrl = $this->pollTaskUntilSuccess($apiKey, $taskId, maxPolls: 120, sleepSeconds: 4);
        $downloaded = $this->downloadAsset($videoUrl, 'video/mp4');

        return [
            'video_bytes' => $downloaded['bytes'],
            'mime_type' => str_starts_with($downloaded['mime_type'], 'video/') ? $downloaded['mime_type'] : 'video/mp4',
            'extension' => 'mp4',
            'duration_seconds' => (float) $duration,
            'external_video_id' => $taskId,
            'source_video_url' => $videoUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createTask(string $apiKey, array $payload): string
    {
        $url = "{$this->baseUrl()}/api/v1/jobs/createTask";

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(45)
            ->post($url, $payload);

        if ($response->failed()) {
            $message = $response->json('msg') ?? $response->json('message') ?? $response->body();
            throw new RuntimeException("Kie.ai createTask lỗi ({$response->status()}): {$message}");
        }

        $code = (int) ($response->json('code') ?? 200);
        if ($code !== 200) {
            $message = (string) ($response->json('msg') ?? 'Kie.ai từ chối yêu cầu.');
            throw new RuntimeException("Kie.ai createTask thất bại ({$code}): {$message}");
        }

        $taskId = trim((string) ($response->json('data.taskId') ?? $response->json('taskId') ?? ''));
        if ($taskId === '') {
            throw new RuntimeException('Kie.ai không trả về taskId hợp lệ.');
        }

        return $taskId;
    }

    private function pollTaskUntilSuccess(string $apiKey, string $taskId, int $maxPolls, int $sleepSeconds): string
    {
        $url = "{$this->baseUrl()}/api/v1/jobs/recordInfo";

        for ($poll = 1; $poll <= $maxPolls; $poll++) {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(30)
                ->get($url, ['taskId' => $taskId]);

            if ($response->failed()) {
                $message = $response->json('msg') ?? $response->body();
                throw new RuntimeException("Kie.ai recordInfo lỗi ({$response->status()}): {$message}");
            }

            $data = $response->json('data');
            if (! is_array($data)) {
                $data = $response->json() ?? [];
            }

            $state = strtolower(trim((string) ($data['state'] ?? 'waiting')));

            if ($state === 'success') {
                $resultUrl = $this->extractFirstResultUrl($data);
                if ($resultUrl !== null) {
                    return $resultUrl;
                }

                throw new RuntimeException('Kie.ai hoàn tất tác vụ nhưng không trả về URL kết quả.');
            }

            if (in_array($state, ['fail', 'failed', 'error'], true)) {
                $reason = trim((string) ($data['failMsg'] ?? $data['msg'] ?? 'Tác vụ thất bại trên Kie.ai.'));
                throw new RuntimeException("Kie.ai xử lý thất bại: {$reason}");
            }

            if ($poll < $maxPolls && ! app()->runningUnitTests()) {
                sleep($sleepSeconds);
            }
        }

        throw new RuntimeException('Kie.ai xử lý quá thời gian chờ. Vui lòng thử lại sau.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractFirstResultUrl(array $data): ?string
    {
        $rawResult = $data['resultJson'] ?? null;
        if (is_string($rawResult) && trim($rawResult) !== '') {
            $decoded = json_decode($rawResult, true);
            $rawResult = is_array($decoded) ? $decoded : null;
        }

        if (is_array($rawResult)) {
            $urls = $rawResult['resultUrls'] ?? $rawResult['urls'] ?? null;
            if (is_array($urls) && isset($urls[0]) && is_string($urls[0]) && trim($urls[0]) !== '') {
                return trim($urls[0]);
            }
            if (is_string($rawResult['url'] ?? null) && trim($rawResult['url']) !== '') {
                return trim($rawResult['url']);
            }
        }

        if (is_array($data['resultUrls'] ?? null) && isset($data['resultUrls'][0]) && is_string($data['resultUrls'][0])) {
            return trim($data['resultUrls'][0]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<int, string>
     */
    private function resolveReferencePublicUrls(array $options): array
    {
        $apiKey = $this->requireApiKey();
        $specs = [];

        if (! empty($options['reference_images']) && is_array($options['reference_images'])) {
            foreach ($options['reference_images'] as $item) {
                if (is_array($item)) {
                    $specs[] = $item;
                }
            }
        } elseif (! empty($options['reference_image_urls']) && is_array($options['reference_image_urls'])) {
            foreach ($options['reference_image_urls'] as $url) {
                if (is_string($url) && trim($url) !== '') {
                    $specs[] = ['url' => trim($url)];
                }
            }
        }

        $urls = [];
        foreach (array_slice($specs, 0, 14) as $spec) {
            $publicUrl = $this->ensurePublicAssetUrl($apiKey, $spec);
            if ($publicUrl !== null && ! in_array($publicUrl, $urls, true)) {
                $urls[] = $publicUrl;
            }
        }

        return $urls;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function ensurePublicAssetUrl(string $apiKey, array $spec): ?string
    {
        $url = trim((string) ($spec['url'] ?? ''));
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && ! $this->isLocalUrl($url)) {
            return $url;
        }

        $binary = $this->loadSpecBinary($spec);
        if ($binary === null) {
            return null;
        }

        return $this->uploadBase64ToKie($apiKey, $binary['bytes'], $binary['mime_type'], $binary['filename']);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{bytes: string, mime_type: string, filename: string}|null
     */
    private function loadSpecBinary(array $spec): ?array
    {
        if (is_string($spec['bytes'] ?? null) && $spec['bytes'] !== '') {
            $mime = (string) ($spec['mime_type'] ?? 'image/png');

            return [
                'bytes' => $spec['bytes'],
                'mime_type' => $mime,
                'filename' => 'ref.'.($mime === 'image/jpeg' ? 'jpg' : 'png'),
            ];
        }

        if (is_string($spec['data_url'] ?? null) && preg_match('/^data:(image\/[a-zA-Z0-9+.-]+);base64,(.+)$/s', $spec['data_url'], $m)) {
            $bytes = base64_decode($m[2], true);
            if ($bytes !== false && $bytes !== '') {
                return [
                    'bytes' => $bytes,
                    'mime_type' => strtolower($m[1]),
                    'filename' => 'ref.png',
                ];
            }
        }

        $url = trim((string) ($spec['url'] ?? ''));
        if ($url === '') {
            return null;
        }

        if (str_contains($url, '/storage/')) {
            $pos = strpos($url, '/storage/');
            if ($pos !== false) {
                $relative = ltrim(substr($url, $pos + strlen('/storage/')), '/');
                if ($relative !== '' && Storage::disk('public')->exists($relative)) {
                    $bytes = Storage::disk('public')->get($relative);
                    if ($bytes !== '') {
                        $lower = strtolower($relative);
                        $mime = str_ends_with($lower, '.jpg') || str_ends_with($lower, '.jpeg')
                            ? 'image/jpeg'
                            : (str_ends_with($lower, '.webp') ? 'image/webp' : 'image/png');

                        return [
                            'bytes' => $bytes,
                            'mime_type' => $mime,
                            'filename' => basename($relative) ?: 'ref.png',
                        ];
                    }
                }
            }
        }

        if (filter_var($url, FILTER_VALIDATE_URL)) {
            try {
                $resp = Http::timeout(20)->get($url);
                if ($resp->successful() && $resp->body() !== '') {
                    $ct = explode(';', (string) $resp->header('Content-Type'))[0];

                    return [
                        'bytes' => $resp->body(),
                        'mime_type' => str_starts_with($ct, 'image/') ? $ct : 'image/png',
                        'filename' => 'ref.png',
                    ];
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function uploadBase64ToKie(string $apiKey, string $bytes, string $mimeType, string $filename): ?string
    {
        $uploadBase = rtrim((string) config('services.kie.upload_base_url', 'https://kieai.redpandaai.co'), '/');
        $resp = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(30)
            ->post("{$uploadBase}/api/file-base64-upload", [
                'base64Data' => "data:{$mimeType};base64,".base64_encode($bytes),
                'uploadPath' => 'storytoscene',
                'fileName' => $filename,
            ]);

        if ($resp->failed()) {
            return null;
        }

        $url = trim((string) ($resp->json('data.downloadUrl') ?? $resp->json('data.fileUrl') ?? $resp->json('data.url') ?? ''));

        return $url !== '' ? $url : null;
    }

    /**
     * @return array{bytes: string, mime_type: string}
     */
    private function downloadAsset(string $url, string $defaultMime): array
    {
        $resp = Http::timeout(180)->get($url);
        if (! $resp->successful() || $resp->body() === '') {
            throw new RuntimeException('Không tải được file kết quả từ Kie.ai về hệ thống.');
        }

        $headerMime = strtolower(trim(explode(';', (string) $resp->header('Content-Type'))[0]));
        $mime = ($headerMime !== '' && $headerMime !== 'application/octet-stream') ? $headerMime : $defaultMime;

        return [
            'bytes' => $resp->body(),
            'mime_type' => $mime,
        ];
    }

    private function normalizeAspectRatio(string $aspectRatio): string
    {
        $clean = trim($aspectRatio);

        return in_array($clean, ['1:1', '3:4', '4:3', '9:16', '16:9', '2:3', '3:2', '21:9'], true)
            ? $clean
            : '16:9';
    }

    private function isLocalUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === '' || in_array($host, ['localhost', '127.0.0.1', 'nginx', 'web'], true);
    }

    private function apiKey(): string
    {
        return trim((string) config('services.kie.key', ''));
    }

    private function requireApiKey(): string
    {
        $key = $this->apiKey();
        if ($key === '') {
            throw new RuntimeException('Chưa cấu hình KIE_API_KEY trong backend.');
        }

        return $key;
    }

    private function baseUrl(): string
    {
        $raw = rtrim(trim((string) config('services.kie.base_url', 'https://api.kie.ai')), '/');
        if ($raw === '' || preg_match('#^https?://kie\.ai$#i', $raw) === 1) {
            return 'https://api.kie.ai';
        }

        return $raw;
    }
}

<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\VideoProviderDriverInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class HuggingFaceWanService implements VideoProviderDriverInterface
{
    public function isConfigured(): bool
    {
        if ($this->driver() === 'inference') {
            return $this->apiToken() !== '';
        }

        return $this->apiToken() !== '' && $this->spaceUrl() !== '';
    }

    /**
     * Tạo clip I2V bằng Wan 2.1 trên Hugging Face (hỗ trợ cả ZeroGPU Space miễn phí và HF Inference Router).
     */
    public function generateShotVideo(
        string $sourceImageUrl,
        string $motionPrompt,
        int $durationSeconds = 5,
        string $aspectRatio = '16:9',
        ?string $audioUrl = null,
        bool $lipSync = false,
        ?string $cameraMovement = null
    ): array {
        $imageBinary = $this->loadImageBytes($sourceImageUrl);

        if ($this->driver() === 'inference') {
            return $this->callInferenceRouter($imageBinary, $sourceImageUrl, $motionPrompt, $durationSeconds);
        }

        return $this->callGradioSpace($imageBinary, $motionPrompt, $durationSeconds, $aspectRatio);
    }

    /**
     * @param  array{bytes: string, filename: string, mime_type: string}  $imageBinary
     * @return array{video_bytes: string, mime_type: string, extension: string, duration_seconds: float, external_video_id: string, source_video_url: string}
     */
    private function callGradioSpace(
        array $imageBinary,
        string $motionPrompt,
        int $durationSeconds,
        string $aspectRatio
    ): array {
        $spaceUrl = $this->spaceUrl();
        $token = $this->apiToken();
        $headers = $token !== '' ? ['Authorization' => "Bearer {$token}"] : [];

        // 1. Upload ảnh khung hình Bước 6 lên Space
        $uploadResp = Http::withHeaders($headers)
            ->timeout(60)
            ->attach('files', $imageBinary['bytes'], $imageBinary['filename'], ['Content-Type' => $imageBinary['mime_type']])
            ->post("{$spaceUrl}/gradio_api/upload");

        if ($uploadResp->failed()) {
            throw new RuntimeException("Hugging Face Space upload ảnh thất bại ({$uploadResp->status()}): {$uploadResp->body()}");
        }

        $uploadedPath = trim((string) ($uploadResp->json('0') ?? ''));
        if ($uploadedPath === '' && is_array($uploadResp->json('0'))) {
            $uploadedPath = trim((string) ($uploadResp->json('0.path') ?? ''));
        }
        if ($uploadedPath === '') {
            throw new RuntimeException('Hugging Face Space không trả về đường dẫn file ảnh đã tải lên.');
        }

        // 2. Đọc schema /gradio_api/info (có cache) để tự ghép tham số phù hợp Space Wan 2.1
        $endpointSpec = $this->discoverSpaceI2vEndpoint($spaceUrl, $headers);
        $apiName = ltrim($endpointSpec['api_name'], '/');
        $fileData = [
            'path' => $uploadedPath,
            'meta' => ['_type' => 'gradio.FileData'],
        ];
        $payloadData = $this->buildSpaceArguments(
            $endpointSpec['parameters'],
            $fileData,
            $motionPrompt,
            min(5, max(3, $durationSeconds)),
            $aspectRatio
        );

        $callResp = Http::withHeaders(array_merge($headers, [
            'Content-Type' => 'application/json',
        ]))
            ->timeout(60)
            ->post("{$spaceUrl}/gradio_api/call/{$apiName}", [
                'data' => $payloadData,
            ]);

        if ($callResp->failed()) {
            throw new RuntimeException("Hugging Face Space từ chối job Wan 2.1 ({$callResp->status()}): {$callResp->body()}");
        }

        $eventId = trim((string) $callResp->json('event_id', ''));
        if ($eventId === '') {
            throw new RuntimeException('Hugging Face Space không trả về event_id theo dõi tiến trình.');
        }

        // 3. Chờ kết quả qua SSE /gradio_api/call/{apiName}/{eventId}
        $sseUrl = "{$spaceUrl}/gradio_api/call/{$apiName}/{$eventId}";
        $videoUrl = $this->waitForGradioEventVideoUrl($sseUrl, $spaceUrl, $headers);

        $downloadResp = Http::withHeaders($headers)->timeout(180)->get($videoUrl);
        if (! $downloadResp->successful() || $downloadResp->body() === '') {
            throw new RuntimeException('Không thể tải file video MP4 từ Hugging Face Space về hệ thống.');
        }

        return [
            'video_bytes' => $downloadResp->body(),
            'mime_type' => 'video/mp4',
            'extension' => 'mp4',
            'duration_seconds' => (float) min(5, max(3, $durationSeconds)),
            'external_video_id' => $eventId,
            'source_video_url' => $videoUrl,
        ];
    }

    /**
     * @param  array{bytes: string, filename: string, mime_type: string}  $imageBinary
     * @return array{video_bytes: string, mime_type: string, extension: string, duration_seconds: float, external_video_id: string, source_video_url: string}
     */
    private function callInferenceRouter(
        array $imageBinary,
        string $sourceImageUrl,
        string $motionPrompt,
        int $durationSeconds
    ): array {
        $token = $this->apiToken();
        if ($token === '') {
            throw new RuntimeException('Chưa cấu hình HUGGINGFACE_API_TOKEN trong backend.');
        }

        $url = rtrim((string) config('services.huggingface.wan_inference_url'), '/');
        $imageInput = filter_var($sourceImageUrl, FILTER_VALIDATE_URL) && ! $this->isLocalUrl($sourceImageUrl)
            ? $sourceImageUrl
            : 'data:'.$imageBinary['mime_type'].';base64,'.base64_encode($imageBinary['bytes']);

        $response = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $response = Http::withToken($token)
                ->timeout(240)
                ->post($url, [
                    'inputs' => $motionPrompt,
                    'parameters' => [
                        'image' => $imageInput,
                    ],
                ]);

            if ($response->status() === 503 && $attempt < 3) {
                sleep(8);

                continue;
            }
            break;
        }

        if ($response === null || $response->failed()) {
            $status = $response ? $response->status() : 500;
            $body = $response ? $response->body() : '';
            throw new RuntimeException("Hugging Face Inference lỗi ({$status}): {$body}");
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        if (str_contains($contentType, 'video/')) {
            return [
                'video_bytes' => $response->body(),
                'mime_type' => 'video/mp4',
                'extension' => 'mp4',
                'duration_seconds' => (float) min(5, max(3, $durationSeconds)),
                'external_video_id' => 'hf_inf_'.uniqid(),
                'source_video_url' => $url,
            ];
        }

        $json = $response->json();
        $videoUrl = is_array($json) ? ($json['video_url'] ?? $json['url'] ?? null) : null;
        if (! is_string($videoUrl) || $videoUrl === '') {
            throw new RuntimeException('Hugging Face Inference không trả về dữ liệu video hợp lệ.');
        }

        $download = Http::timeout(180)->get($videoUrl);
        if (! $download->successful() || $download->body() === '') {
            throw new RuntimeException('Không tải được file video từ Hugging Face Inference.');
        }

        return [
            'video_bytes' => $download->body(),
            'mime_type' => 'video/mp4',
            'extension' => 'mp4',
            'duration_seconds' => (float) min(5, max(3, $durationSeconds)),
            'external_video_id' => 'hf_inf_'.uniqid(),
            'source_video_url' => $videoUrl,
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{api_name: string, parameters: array<int, array<string, mixed>>}
     */
    private function discoverSpaceI2vEndpoint(string $spaceUrl, array $headers): array
    {
        return Cache::remember('hf_wan_info_'.sha1($spaceUrl), now()->addMinutes(30), function () use ($spaceUrl, $headers): array {
            $resp = Http::withHeaders($headers)->timeout(20)->get("{$spaceUrl}/gradio_api/info");
            if ($resp->successful()) {
                $named = $resp->json('named_endpoints', []);
                if (is_array($named)) {
                    // Ưu tiên endpoint có từ khóa i2v / generate / predict nhận đầu vào ảnh
                    foreach ($named as $name => $meta) {
                        $params = $meta['parameters'] ?? [];
                        if (! is_array($params)) {
                            continue;
                        }
                        foreach ($params as $p) {
                            $component = strtolower((string) ($p['component'] ?? ''));
                            if (str_contains($component, 'image')) {
                                return [
                                    'api_name' => (string) $name,
                                    'parameters' => $params,
                                ];
                            }
                        }
                    }

                    $firstName = array_key_first($named);
                    if ($firstName !== null) {
                        return [
                            'api_name' => (string) $firstName,
                            'parameters' => is_array($named[$firstName]['parameters'] ?? null)
                                ? $named[$firstName]['parameters']
                                : [],
                        ];
                    }
                }
            }

            return [
                'api_name' => 'predict',
                'parameters' => [],
            ];
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $parameters
     * @param  array<string, mixed>  $fileData
     * @return array<int, mixed>
     */
    private function buildSpaceArguments(
        array $parameters,
        array $fileData,
        string $motionPrompt,
        int $durationSeconds,
        string $aspectRatio
    ): array {
        if (empty($parameters)) {
            return [
                $fileData,
                $motionPrompt,
                $aspectRatio === '9:16' ? '480*832' : '832*480',
                5.0,
                $durationSeconds,
                -1,
            ];
        }

        $args = [];
        $promptInjected = false;
        $imageInjected = false;

        foreach ($parameters as $param) {
            $component = strtolower((string) ($param['component'] ?? ''));
            $paramName = strtolower((string) ($param['parameter_name'] ?? $param['label'] ?? ''));
            $default = $param['parameter_default'] ?? null;

            if (! $imageInjected && str_contains($component, 'image')) {
                $args[] = $fileData;
                $imageInjected = true;
                continue;
            }

            if (! $promptInjected && (str_contains($component, 'textbox') || str_contains($paramName, 'prompt')) && ! str_contains($paramName, 'negative')) {
                $args[] = $motionPrompt;
                $promptInjected = true;
                continue;
            }

            if (str_contains($paramName, 'duration')) {
                $args[] = $durationSeconds;
                continue;
            }

            if (str_contains($paramName, 'size') || str_contains($paramName, 'resolution')) {
                if (is_string($default) && $default !== '') {
                    $args[] = $default;
                } else {
                    $args[] = $aspectRatio === '9:16' ? '480*832' : '832*480';
                }
                continue;
            }

            $args[] = $default;
        }

        return $args;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function waitForGradioEventVideoUrl(string $sseUrl, string $spaceUrl, array $headers): string
    {
        $response = Http::withHeaders($headers)
            ->timeout(300)
            ->get($sseUrl);

        if ($response->failed()) {
            throw new RuntimeException("Lỗi theo dõi tiến trình Hugging Face Space ({$response->status()}): {$response->body()}");
        }

        $body = $response->body();
        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
        $currentEvent = '';

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, 'event:')) {
                $currentEvent = trim(substr($trimmed, 6));
                continue;
            }

            if (! str_starts_with($trimmed, 'data:')) {
                continue;
            }

            $dataRaw = trim(substr($trimmed, 5));
            $decoded = json_decode($dataRaw, true);

            if ($currentEvent === 'error') {
                $msg = is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : $dataRaw;
                throw new RuntimeException("Hugging Face Space xử lý thất bại (có thể do hết quota ZeroGPU hoặc quá tải): {$msg}");
            }

            if ($currentEvent === 'complete' && is_array($decoded)) {
                $videoUrl = $this->extractVideoUrlFromOutput($decoded, $spaceUrl);
                if ($videoUrl !== null) {
                    return $videoUrl;
                }
            }
        }

        throw new RuntimeException('Hugging Face Space chưa trả về file video hợp lệ (có thể hàng đợi quá lâu).');
    }

    /**
     * @param  array<mixed>  $node
     */
    private function extractVideoUrlFromOutput(array $node, string $spaceUrl): ?string
    {
        if (isset($node['video']) && is_array($node['video'])) {
            $fromNested = $this->extractVideoUrlFromOutput($node['video'], $spaceUrl);
            if ($fromNested !== null) {
                return $fromNested;
            }
        }

        if (is_string($node['url'] ?? null) && trim($node['url']) !== '') {
            return trim($node['url']);
        }

        if (is_string($node['path'] ?? null) && trim($node['path']) !== '') {
            $path = ltrim(trim($node['path']), '/');

            return "{$spaceUrl}/gradio_api/file={$path}";
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $found = $this->extractVideoUrlFromOutput($value, $spaceUrl);
                if ($found !== null) {
                    return $found;
                }
            } elseif (is_string($value) && str_contains(strtolower($value), '.mp4')) {
                return str_starts_with($value, 'http')
                    ? $value
                    : "{$spaceUrl}/gradio_api/file=".ltrim($value, '/');
            }
        }

        return null;
    }

    /**
     * @return array{bytes: string, filename: string, mime_type: string}
     */
    private function loadImageBytes(string $sourceImageUrl): array
    {
        $relative = null;
        if (str_contains($sourceImageUrl, '/storage/')) {
            $pos = strpos($sourceImageUrl, '/storage/');
            if ($pos !== false) {
                $relative = ltrim(substr($sourceImageUrl, $pos + strlen('/storage/')), '/');
            }
        }

        if ($relative !== null && Storage::disk('public')->exists($relative)) {
            $bytes = Storage::disk('public')->get($relative);
            if ($bytes !== '') {
                return [
                    'bytes' => $bytes,
                    'filename' => basename($relative) ?: 'frame.png',
                    'mime_type' => str_ends_with(strtolower($relative), '.jpg') ? 'image/jpeg' : 'image/png',
                ];
            }
        }

        $resp = Http::timeout(30)->get($sourceImageUrl);
        if ($resp->failed() || $resp->body() === '') {
            throw new RuntimeException('Không đọc được ảnh khung hình Bước 6 để gửi sang Hugging Face Wan 2.1.');
        }

        $contentType = explode(';', (string) $resp->header('Content-Type'))[0];

        return [
            'bytes' => $resp->body(),
            'filename' => 'keyframe.png',
            'mime_type' => str_starts_with($contentType, 'image/') ? $contentType : 'image/png',
        ];
    }

    private function isLocalUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1', 'nginx', 'web'], true);
    }

    private function apiToken(): string
    {
        return trim((string) config('services.huggingface.api_token', ''));
    }

    private function spaceUrl(): string
    {
        return rtrim((string) config('services.huggingface.wan_space_url', 'https://wan-ai-wan2-1-i2v-14b-480p.hf.space'), '/');
    }

    private function driver(): string
    {
        return strtolower(trim((string) config('services.huggingface.driver', 'space')));
    }
}

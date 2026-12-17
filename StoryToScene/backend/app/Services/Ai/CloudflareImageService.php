<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudflareImageService
{
    private const DEFAULT_MODEL = '@cf/black-forest-labs/flux-1-schnell';

    public function isConfigured(): bool
    {
        return filled(config('services.cloudflare.account_id'))
            && filled(config('services.cloudflare.api_token'));
    }

    /**
     * Gọi Cloudflare Workers AI để tạo ảnh nhân vật hoặc khung hình (hỗ trợ JSON base64 và raw image binary).
     *
     * @param  array{aspect_ratio?: string, negative_prompt?: string|null, reference_image_urls?: array<int, string>}  $options
     * @return array{base64: string, mime_type: string}
     */
    public function generateImage(string $prompt, string $tier = 'standard', array $options = []): array
    {
        $accountId = trim((string) config('services.cloudflare.account_id'));
        $apiToken = trim((string) config('services.cloudflare.api_token'));

        if ($accountId === '' || $apiToken === '') {
            throw new RuntimeException('Chưa cấu hình CLOUDFLARE_ACCOUNT_ID hoặc CLOUDFLARE_API_TOKEN trong file .env của backend.');
        }

        $model = trim((string) (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL));
        $url = "https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}";

        $qualityHint = $tier === 'premium'
            ? 'high-detail cinematic keyframe still, sharp focus, balanced studio lighting, crisp textures'
            : 'clean cinematic concept keyframe still, clear facial features, balanced lighting';

        $fullPrompt = str_contains(strtolower($prompt), 'style:')
            ? $prompt
            : "{$prompt} Style: {$qualityHint}.";

        $payload = ['prompt' => $fullPrompt];
        if (str_contains(strtolower($model), 'flux')) {
            $payload['steps'] = $tier === 'premium' ? 8 : 4;
        }

        $negativePrompt = trim((string) ($options['negative_prompt'] ?? ''));
        if ($negativePrompt !== '' && ! str_contains(strtolower($model), 'flux-1-schnell')) {
            $payload['negative_prompt'] = $negativePrompt;
        }

        $aspectRatio = (string) ($options['aspect_ratio'] ?? '');
        if ($aspectRatio !== '' && ! str_contains(strtolower($model), 'flux-1-schnell')) {
            [$width, $height] = match ($aspectRatio) {
                '9:16' => [768, 1344],
                '1:1' => [1024, 1024],
                default => [1344, 768],
            };
            $payload['width'] = $width;
            $payload['height'] = $height;
        }

        $response = Http::timeout(90)
            ->withToken($apiToken)
            ->post($url, $payload);

        if ($response->failed()) {
            $errorMsg = $response->json('errors.0.message')
                ?? $response->json('error')
                ?? $response->body();
            throw new RuntimeException("Lỗi gọi Cloudflare AI ({$response->status()}): {$errorMsg}");
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        // Một số model Cloudflare (như Flux) trả JSON { result: { image: "<base64>" } }
        if (str_contains($contentType, 'application/json')) {
            $base64 = $response->json('result.image');
            if (! is_string($base64) || trim($base64) === '') {
                throw new RuntimeException('Cloudflare AI không trả về dữ liệu ảnh hợp lệ.');
            }

            return [
                'base64' => $base64,
                'mime_type' => 'image/png',
            ];
        }

        // Các model SDXL / Lightning trả trực tiếp binary image (image/png hoặc image/jpeg)
        $body = $response->body();
        if ($body === '') {
            throw new RuntimeException('Cloudflare AI trả về dữ liệu ảnh rỗng.');
        }

        $mimeType = str_starts_with($contentType, 'image/')
            ? explode(';', $contentType)[0]
            : 'image/png';

        return [
            'base64' => base64_encode($body),
            'mime_type' => $mimeType,
        ];
    }
}

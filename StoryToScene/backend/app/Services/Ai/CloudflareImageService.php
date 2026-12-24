<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CloudflareImageService
{
    private const DEFAULT_MODEL = '@cf/black-forest-labs/flux-1-schnell';

    private const FLUX2_MAX_REF_DIMENSION = 504;

    public function isConfigured(): bool
    {
        return filled(config('services.cloudflare.account_id'))
            && filled(config('services.cloudflare.api_token'));
    }

    /**
     * Gọi Cloudflare Workers AI để tạo ảnh nhân vật hoặc khung hình (hỗ trợ JSON và multipart flux-2-dev kèm reference images).
     *
     * @param  array{
     *   aspect_ratio?: string,
     *   negative_prompt?: string|null,
     *   reference_image_urls?: array<int, string>,
     *   reference_images?: array<int, array{url?: string, label?: string, bytes?: string, mime_type?: string}>
     * }  $options
     * @return array{base64: string, mime_type: string}
     */
    public function generateImage(string $prompt, string $tier = 'standard', array $options = []): array
    {
        $accountId = trim((string) config('services.cloudflare.account_id'));
        $apiToken = trim((string) config('services.cloudflare.api_token'));

        if ($accountId === '' || $apiToken === '') {
            throw new RuntimeException('Chưa cấu hình CLOUDFLARE_ACCOUNT_ID hoặc CLOUDFLARE_API_TOKEN trong file .env của backend.');
        }

        $model = trim((string) (($options['model_code'] ?? null) ?: (config('services.cloudflare.image_model') ?: self::DEFAULT_MODEL)));
        $url = "https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}";

        $qualityHint = $tier === 'premium'
            ? 'high-detail photorealistic film still, natural human skin texture, sharp focus, balanced cinema lighting'
            : 'clean natural film still, realistic lighting, clear facial features';

        $fullPrompt = str_contains(strtolower($prompt), 'style:')
            ? $prompt
            : "{$prompt} Style: {$qualityHint}.";

        if ($this->isFlux2Model($model)) {
            $response = $this->sendFlux2MultipartRequest($apiToken, $url, $fullPrompt, $tier, $options);
        } else {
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
                    '3:4' => [768, 1024],
                    default => [1344, 768],
                };
                $payload['width'] = $width;
                $payload['height'] = $height;
            }

            $response = Http::timeout(90)
                ->withToken($apiToken)
                ->post($url, $payload);
        }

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

    private function isFlux2Model(string $model): bool
    {
        return str_contains(strtolower($model), 'flux-2-');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function sendFlux2MultipartRequest(
        string $apiToken,
        string $url,
        string $fullPrompt,
        string $tier,
        array $options
    ): Response {
        $aspectRatio = trim((string) ($options['aspect_ratio'] ?? '16:9'));
        [$width, $height] = $this->resolveFlux2Dimensions($aspectRatio, $tier);
        $steps = $tier === 'premium' ? 18 : 12;

        $fields = [
            'prompt' => $fullPrompt,
            'steps' => (string) $steps,
            'width' => (string) $width,
            'height' => (string) $height,
        ];

        $request = Http::timeout(120)
            ->withToken($apiToken)
            ->asMultipart();

        $references = $this->collectReferenceBinaries($options);
        foreach ($references as $index => $ref) {
            $request = $request->attach(
                "input_image_{$index}",
                $ref['bytes'],
                "ref_{$index}.{$ref['ext']}",
                ['Content-Type' => $ref['mime_type']]
            );
        }

        return $request->post($url, $fields);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveFlux2Dimensions(string $aspectRatio, string $tier): array
    {
        $isPremium = $tier === 'premium';

        return match ($aspectRatio) {
            '3:4' => $isPremium ? [576, 768] : [512, 640],
            '9:16' => $isPremium ? [576, 1024] : [512, 896],
            '1:1' => $isPremium ? [768, 768] : [512, 512],
            default => $isPremium ? [896, 512] : [768, 448],
        };
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<int, array{bytes: string, mime_type: string, ext: string}>
     */
    private function collectReferenceBinaries(array $options): array
    {
        $items = [];

        if (! empty($options['reference_images']) && is_array($options['reference_images'])) {
            foreach ($options['reference_images'] as $spec) {
                if (! is_array($spec)) {
                    continue;
                }
                if (is_string($spec['bytes'] ?? null) && $spec['bytes'] !== '') {
                    $items[] = $this->resizeReferenceImageForFlux2($spec['bytes'], (string) ($spec['mime_type'] ?? 'image/jpeg'));
                } elseif (is_string($spec['url'] ?? null) && trim($spec['url']) !== '') {
                    $fetched = $this->fetchReferenceBytes(trim($spec['url']));
                    if ($fetched !== null) {
                        $items[] = $this->resizeReferenceImageForFlux2($fetched['bytes'], $fetched['mime_type']);
                    }
                }
                if (count($items) >= 4) {
                    break;
                }
            }
        }

        if (empty($items) && ! empty($options['reference_image_urls']) && is_array($options['reference_image_urls'])) {
            foreach ($options['reference_image_urls'] as $url) {
                if (! is_string($url) || trim($url) === '') {
                    continue;
                }
                $fetched = $this->fetchReferenceBytes(trim($url));
                if ($fetched !== null) {
                    $items[] = $this->resizeReferenceImageForFlux2($fetched['bytes'], $fetched['mime_type']);
                }
                if (count($items) >= 4) {
                    break;
                }
            }
        }

        return $items;
    }

    /**
     * @return array{bytes: string, mime_type: string}|null
     */
    private function fetchReferenceBytes(string $url): ?array
    {
        try {
            $path = (string) parse_url($url, PHP_URL_PATH);
            if ($path !== '' && str_contains($path, '/storage/')) {
                $relative = ltrim(substr($path, strpos($path, '/storage/') + strlen('/storage/')), '/');
                if ($relative !== '' && Storage::disk('public')->exists($relative)) {
                    $bytes = Storage::disk('public')->get($relative);
                    $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'jpg', 'jpeg' => 'image/jpeg',
                        'webp' => 'image/webp',
                        default => 'image/png',
                    };

                    return ['bytes' => $bytes, 'mime_type' => $mime];
                }
            }

            if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
                $resp = Http::timeout(20)->get($url);
                if ($resp->successful() && $resp->body() !== '') {
                    $ct = explode(';', (string) $resp->header('Content-Type'))[0];

                    return [
                        'bytes' => $resp->body(),
                        'mime_type' => str_starts_with($ct, 'image/') ? $ct : 'image/png',
                    ];
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Resize ảnh tham chiếu xuống <= 504px (nhỏ hơn giới hạn 512x512 của flux-2-dev).
     *
     * @return array{bytes: string, mime_type: string, ext: string}
     */
    private function resizeReferenceImageForFlux2(string $rawBytes, string $fallbackMime = 'image/jpeg'): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return ['bytes' => $rawBytes, 'mime_type' => $fallbackMime, 'ext' => 'jpg'];
        }

        $src = @imagecreatefromstring($rawBytes);
        if ($src === false) {
            return ['bytes' => $rawBytes, 'mime_type' => $fallbackMime, 'ext' => 'jpg'];
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $maxSide = max($origW, $origH);

        if ($maxSide <= self::FLUX2_MAX_REF_DIMENSION) {
            $target = $src;
        } else {
            $scale = self::FLUX2_MAX_REF_DIMENSION / $maxSide;
            $newW = max(16, (int) round($origW * $scale));
            $newH = max(16, (int) round($origH * $scale));
            $target = imagecreatetruecolor($newW, $newH);
            if ($target === false) {
                imagedestroy($src);

                return ['bytes' => $rawBytes, 'mime_type' => $fallbackMime, 'ext' => 'jpg'];
            }
            imagecopyresampled($target, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
            imagedestroy($src);
        }

        ob_start();
        imagejpeg($target, null, 90);
        $jpegBytes = ob_get_clean();
        imagedestroy($target);

        if (! is_string($jpegBytes) || $jpegBytes === '') {
            return ['bytes' => $rawBytes, 'mime_type' => $fallbackMime, 'ext' => 'jpg'];
        }

        return ['bytes' => $jpegBytes, 'mime_type' => 'image/jpeg', 'ext' => 'jpg'];
    }
}

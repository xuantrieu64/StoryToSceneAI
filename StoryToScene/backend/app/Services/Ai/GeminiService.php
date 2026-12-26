<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GeminiService
{
    private ?string $lastUsedModel = null;

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    public function getLastUsedModel(): ?string
    {
        return $this->lastUsedModel;
    }

    /**
     * Danh sách model ứng viên cho Structured Chat/Storyboard theo thứ tự ưu tiên + dự phòng khi 503/429.
     *
     * @return array<int, string>
     */
    public function resolveStructuredCandidates(?string $modelOverride = null): array
    {
        $ordered = [];
        $push = static function (?string $code) use (&$ordered): void {
            $trimmed = trim((string) $code);
            if ($trimmed !== '' && ! in_array($trimmed, $ordered, true)) {
                $ordered[] = $trimmed;
            }
        };

        $push($modelOverride);
        $push((string) config('services.gemini.model', 'gemini-3.1-flash-lite'));

        try {
            if (Schema::hasTable('ai_models')) {
                $dbModels = AiModel::query()
                    ->where('task_type', AiModel::TASK_CHAT)
                    ->where('is_active', true)
                    ->orderByDesc('is_default_for_task')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->pluck('model_code');

                foreach ($dbModels as $code) {
                    $push((string) $code);
                }
            }
        } catch (\Throwable) {
            // Cho phép chạy độc lập không cần DB ở unit test
        }

        $fallbacks = config('services.gemini.fallback_models', [
            'gemini-3.1-flash-lite',
            'gemini-3.5-flash-lite',
            'gemini-3.6-flash',
        ]);
        if (is_array($fallbacks)) {
            foreach ($fallbacks as $fb) {
                $push((string) $fb);
            }
        }

        if ($ordered === []) {
            $ordered = ['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', 'gemini-3.6-flash'];
        }

        return $ordered;
    }

    /**
     * Gọi Gemini API với system prompt + lịch sử hội thoại, ép JSON có cấu trúc, kèm Auto-Retry & Fallback Model.
     *
     * @param  array<int, array{role: string, text: string}>  $messages
     * @return array<string, mixed>
     */
    public function generateStructuredScriptResponse(string $systemPrompt, array $messages, ?string $modelOverride = null): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        if (trim($apiKey) === '') {
            throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY trong file .env của backend.');
        }

        $this->lastUsedModel = null;
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $candidates = $this->resolveStructuredCandidates($modelOverride);

        $contents = array_map(fn (array $m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['text']]],
        ], $messages);

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.75,
                'responseMimeType' => 'application/json',
            ],
        ];

        $lastStatus = 0;
        $lastMessage = '';
        $sawTransient = false;

        foreach ($candidates as $index => $model) {
            $maxAttempts = $index === 0 ? 2 : 1;

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

                try {
                    $response = Http::timeout(35)
                        ->acceptJson()
                        ->post($url, $payload);
                } catch (\Throwable $e) {
                    $lastStatus = 504;
                    $lastMessage = $e->getMessage();
                    $sawTransient = true;
                    break;
                }

                if ($response->successful()) {
                    $rawText = $response->json('candidates.0.content.parts.0.text');
                    if (! is_string($rawText) || trim($rawText) === '') {
                        throw new RuntimeException('Gemini API không trả về nội dung hợp lệ.');
                    }

                    $this->lastUsedModel = $model;
                    $decoded = $this->decodeJsonPayload($rawText);

                    return is_array($decoded) ? $decoded : ['reply' => trim($rawText)];
                }

                $status = $response->status();
                $apiMessage = (string) ($response->json('error.message') ?? $response->body());
                $lastStatus = $status;
                $lastMessage = $apiMessage;

                if (in_array($status, [429, 500, 502, 503, 504], true)) {
                    $sawTransient = true;
                    if ($attempt < $maxAttempts) {
                        if (! app()->runningUnitTests()) {
                            usleep(350_000);
                        }

                        continue;
                    }

                    break;
                }

                if ($status === 404) {
                    break;
                }

                throw new RuntimeException("Lỗi gọi Gemini API ({$status}): {$apiMessage}");
            }
        }

        if ($sawTransient) {
            $tried = implode(', ', $candidates);
            throw new RuntimeException(
                "Các model AI ({$tried}) hiện đang quá tải tạm thời ({$lastStatus}). Vui lòng bấm Thử lại hoặc chuyển sang model khác ở mục Chọn Model AI. Chi tiết: {$lastMessage}"
            );
        }

        throw new RuntimeException("Lỗi gọi Gemini API ({$lastStatus}): {$lastMessage}");
    }

    private function decodeJsonPayload(string $rawText): ?array
    {
        $trimmed = trim($rawText);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $trimmed, $match)) {
            $trimmed = $match[1];
        }

        $decoded = json_decode($trimmed, true);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
    }

    /**
     * Gọi Gemini API để tạo ảnh (hỗ trợ Multimodal reference images + aspect_ratio + negative_prompt).
     *
     * @param  array{
     *   aspect_ratio?: string,
     *   negative_prompt?: string,
     *   reference_image_urls?: array<int, string>,
     *   reference_images?: array<int, array{url: string, label?: string}>
     * }  $options
     * @return array{base64: string, mime_type: string}
     */
    public function generateImage(string $prompt, string $tier = 'standard', array $options = []): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        if (trim($apiKey) === '') {
            throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY trong file .env của backend.');
        }

        $model = trim((string) ($options['model_code'] ?? config('services.gemini.image_model', 'gemini-3.1-flash-image')));
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $aspectRatio = trim((string) ($options['aspect_ratio'] ?? ''));
        if ($aspectRatio === '') {
            $aspectRatio = '3:4';
        }
        $negativePrompt = trim((string) ($options['negative_prompt'] ?? ''));

        if (str_starts_with(strtolower($model), 'imagen-')) {
            $url = "{$baseUrl}/models/{$model}:predict?key={$apiKey}";
            $imagenPrompt = $negativePrompt !== '' ? "{$prompt}\n\nAvoid: {$negativePrompt}" : $prompt;
            $response = Http::timeout(90)
                ->acceptJson()
                ->post($url, [
                    'instances' => [['prompt' => $imagenPrompt]],
                    'parameters' => [
                        'sampleCount' => 1,
                        'aspectRatio' => $aspectRatio,
                    ],
                ]);

            if ($response->failed()) {
                $apiMessage = $response->json('error.message') ?? $response->body();
                throw new RuntimeException("Lỗi gọi Gemini Imagen API ({$response->status()}): {$apiMessage}");
            }

            $base64 = $response->json('predictions.0.bytesBase64Encoded');
            $mimeType = $response->json('predictions.0.mimeType') ?? 'image/png';
            if (! is_string($base64) || $base64 === '') {
                throw new RuntimeException('Gemini Imagen API không trả về dữ liệu ảnh.');
            }

            return ['base64' => $base64, 'mime_type' => $mimeType];
        }

        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";
        $qualityHint = $tier === 'premium'
            ? 'High-detail cinematic lighting, 8k film still, sharp facial consistency.'
            : 'Clean cinematic storytelling keyframe, clear facial features, balanced lighting.';

        $referenceSpecs = $this->normalizeReferenceSpecs($options);
        $parts = [];
        $attachedLabels = [];

        foreach ($referenceSpecs as $index => $spec) {
            $binary = $this->resolveReferenceBinary($spec['url']);
            if ($binary === null) {
                continue;
            }

            $label = trim((string) ($spec['label'] ?? ''));
            $tag = $label !== '' ? $label : 'Reference #'.($index + 1);
            $attachedLabels[] = $tag;

            $parts[] = ['text' => "Character visual reference ({$tag}) — preserve exact face, hairstyle, age, and signature costume:"];
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $binary['mime_type'],
                    'data' => $binary['base64'],
                ],
            ];
        }

        $instructionLines = [
            $prompt,
            '',
            "Style note: {$qualityHint} Target aspect ratio: {$aspectRatio}.",
        ];

        if (! empty($attachedLabels)) {
            $instructionLines[] = 'CRITICAL IDENTITY LOCK: Match the exact face, silhouette, hair, and outfit of the attached character reference image(s): '.implode(', ', $attachedLabels).'.';
        }
        if ($negativePrompt !== '') {
            $instructionLines[] = "Strict exclusions (do not render): {$negativePrompt}.";
        }

        $parts[] = ['text' => implode("\n", $instructionLines)];

        $generationConfig = [
            'responseModalities' => ['IMAGE', 'TEXT'],
            'imageConfig' => [
                'aspectRatio' => $aspectRatio,
            ],
        ];

        $response = Http::timeout(120)
            ->acceptJson()
            ->post($url, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => $parts,
                    ],
                ],
                'generationConfig' => $generationConfig,
            ]);

        if ($response->status() === 400 && str_contains(strtolower($response->body()), 'imageconfig')) {
            unset($generationConfig['imageConfig']);
            $response = Http::timeout(120)
                ->acceptJson()
                ->post($url, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => $parts,
                        ],
                    ],
                    'generationConfig' => $generationConfig,
                ]);
        }

        if ($response->failed()) {
            $apiMessage = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Lỗi gọi Gemini Image API ({$response->status()}): {$apiMessage}");
        }

        $candidateParts = $response->json('candidates.0.content.parts', []);
        foreach ($candidateParts as $part) {
            if (isset($part['inlineData']['data']) && is_string($part['inlineData']['data'])) {
                return [
                    'base64' => $part['inlineData']['data'],
                    'mime_type' => $part['inlineData']['mimeType'] ?? 'image/png',
                ];
            }
        }

        throw new RuntimeException('Gemini không trả về ảnh hợp lệ trong phản hồi.');
    }

    /**
     * Dịch mô tả tiếng Việt sang tiếng Anh ngắn gọn phục vụ image/video prompt (có cache).
     */
    public function translateVisualTextToEnglish(string $text, string $contextHint = ''): string
    {
        $clean = trim($text);
        if ($clean === '' || ! $this->isConfigured()) {
            return $clean;
        }

        if (! preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $clean)) {
            return $clean;
        }

        $cacheKey = 'gemini_visual_en_'.sha1($contextHint.'|'.$clean);

        return Cache::remember($cacheKey, now()->addDays(7), function () use ($clean, $contextHint): string {
            $apiKey = (string) config('services.gemini.api_key');
            $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
            $candidates = $this->resolveStructuredCandidates(null);

            foreach ($candidates as $model) {
                $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

                try {
                    $response = Http::timeout(20)
                        ->acceptJson()
                        ->post($url, [
                            'contents' => [
                                [
                                    'role' => 'user',
                                    'parts' => [
                                        [
                                            'text' => "Translate this film production visual description into concise, vivid English for an AI image/video prompt. Output ONLY the English phrase, no quotes or explanations.\nContext: {$contextHint}\nText: {$clean}",
                                        ],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.2,
                            ],
                        ]);

                    if ($response->successful()) {
                        $translated = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                        if ($translated !== '') {
                            return trim($translated, " \t\n\r\0\x0B\"'");
                        }
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            return $clean;
        });
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<int, array{url: string, label: string}>
     */
    private function normalizeReferenceSpecs(array $options): array
    {
        $specs = [];

        if (! empty($options['reference_images']) && is_array($options['reference_images'])) {
            foreach ($options['reference_images'] as $item) {
                if (is_array($item) && is_string($item['url'] ?? null) && trim($item['url']) !== '') {
                    $specs[] = [
                        'url' => trim($item['url']),
                        'label' => trim((string) ($item['label'] ?? '')),
                    ];
                }
            }
        }

        if (empty($specs) && ! empty($options['reference_image_urls']) && is_array($options['reference_image_urls'])) {
            foreach ($options['reference_image_urls'] as $url) {
                if (is_string($url) && trim($url) !== '') {
                    $specs[] = [
                        'url' => trim($url),
                        'label' => '',
                    ];
                }
            }
        }

        return array_slice($specs, 0, 4);
    }

    /**
     * @return array{base64: string, mime_type: string}|null
     */
    private function resolveReferenceBinary(string $url): ?array
    {
        $relative = null;
        if (str_contains($url, '/storage/')) {
            $pos = strpos($url, '/storage/');
            if ($pos !== false) {
                $relative = ltrim(substr($url, $pos + strlen('/storage/')), '/');
            }
        }

        if ($relative !== null && Storage::disk('public')->exists($relative)) {
            $bytes = Storage::disk('public')->get($relative);
            if ($bytes !== '') {
                return [
                    'base64' => base64_encode($bytes),
                    'mime_type' => $this->guessMimeTypeFromBytesOrPath($relative, $bytes),
                ];
            }
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        try {
            $response = Http::timeout(20)->get($url);
            if ($response->failed()) {
                return null;
            }

            $bytes = $response->body();
            if ($bytes === '') {
                return null;
            }

            $headerMime = trim(explode(';', (string) $response->header('Content-Type'))[0]);
            $mime = str_starts_with($headerMime, 'image/')
                ? $headerMime
                : $this->guessMimeTypeFromBytesOrPath($url, $bytes);

            return [
                'base64' => base64_encode($bytes),
                'mime_type' => $mime,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function guessMimeTypeFromBytesOrPath(string $path, string $bytes): string
    {
        $lower = strtolower($path);
        if (str_ends_with($lower, '.jpg') || str_ends_with($lower, '.jpeg')) {
            return 'image/jpeg';
        }
        if (str_ends_with($lower, '.webp')) {
            return 'image/webp';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($bytes, 'RIFF') && str_contains(substr($bytes, 0, 16), 'WEBP')) {
            return 'image/webp';
        }

        return 'image/png';
    }
}

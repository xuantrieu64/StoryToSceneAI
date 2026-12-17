<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiService
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * Gọi Gemini API với system prompt + lịch sử hội thoại và ép trả về JSON có cấu trúc.
     *
     * @param  array<int, array{role: string, text: string}>  $messages
     * @return array<string, mixed>
     */
    public function generateStructuredScriptResponse(string $systemPrompt, array $messages): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        if (trim($apiKey) === '') {
            throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY trong file .env của backend.');
        }

        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $url = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $contents = array_map(fn (array $m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['text']]],
        ], $messages);

        $response = Http::timeout(60)
            ->acceptJson()
            ->post($url, [
                'system_instruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.75,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if ($response->failed()) {
            $apiMessage = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Lỗi gọi Gemini API ({$response->status()}): {$apiMessage}");
        }

        $rawText = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($rawText) || trim($rawText) === '') {
            throw new RuntimeException('Gemini API không trả về nội dung hợp lệ.');
        }

        $decoded = $this->decodeJsonPayload($rawText);
        if (! is_array($decoded)) {
            return ['reply' => trim($rawText)];
        }

        return $decoded;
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
     * Gọi Gemini API để tạo ảnh nhân vật (trả về base64 + mime_type).
     *
     * @return array{base64: string, mime_type: string}
     */
    public function generateImage(string $prompt, string $tier = 'standard'): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        if (trim($apiKey) === '') {
            throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY trong file .env của backend.');
        }

        $model = (string) config('services.gemini.image_model', 'gemini-3.1-flash-image');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if (str_starts_with(strtolower($model), 'imagen-')) {
            $url = "{$baseUrl}/models/{$model}:predict?key={$apiKey}";
            $response = Http::timeout(90)
                ->acceptJson()
                ->post($url, [
                    'instances' => [['prompt' => $prompt]],
                    'parameters' => [
                        'sampleCount' => 1,
                        'aspectRatio' => '3:4',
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
            ? 'High-detail cinematic character portrait, 8k, studio lighting, crisp facial features.'
            : 'Clean character concept art portrait, clear facial features, balanced lighting.';

        $response = Http::timeout(90)
            ->acceptJson()
            ->post($url, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => "{$prompt}\n\nStyle note: {$qualityHint} Aspect ratio 3:4 portrait."]],
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE', 'TEXT'],
                ],
            ]);

        if ($response->failed()) {
            $apiMessage = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Lỗi gọi Gemini Image API ({$response->status()}): {$apiMessage}");
        }

        $parts = $response->json('candidates.0.content.parts', []);
        foreach ($parts as $part) {
            if (isset($part['inlineData']['data']) && is_string($part['inlineData']['data'])) {
                return [
                    'base64' => $part['inlineData']['data'],
                    'mime_type' => $part['inlineData']['mimeType'] ?? 'image/png',
                ];
            }
        }

        throw new RuntimeException('Gemini không trả về ảnh hợp lệ trong phản hồi.');
    }
}

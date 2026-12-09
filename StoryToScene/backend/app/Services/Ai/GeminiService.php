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
        if (!is_string($rawText) || trim($rawText) === '') {
            throw new RuntimeException('Gemini API không trả về nội dung hợp lệ.');
        }

        $decoded = $this->decodeJsonPayload($rawText);
        if (!is_array($decoded)) {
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
}

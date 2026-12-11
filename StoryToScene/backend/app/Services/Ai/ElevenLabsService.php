<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ElevenLabsService
{
    public function isConfigured(): bool
    {
        $key = config('services.elevenlabs.api_key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * Map speed_rate (slow | normal | fast) sang tham số speed của ElevenLabs (0.7 - 1.2).
     */
    public function resolveSpeedMultiplier(string $speedRate): float
    {
        return match ($speedRate) {
            'slow' => 0.82,
            'fast' => 1.18,
            default => 1.0,
        };
    }

    /**
     * Tạo audio TTS từ ElevenLabs API.
     *
     * @return array{audio_bytes: string, mime_type: string, extension: string, duration_seconds: float, model_id: string}
     */
    public function synthesize(
        string $providerVoiceId,
        string $text,
        string $speedRate = 'normal',
        ?string $languageCode = null
    ): array {
        $apiKey = trim((string) config('services.elevenlabs.api_key'));
        if ($apiKey === '') {
            throw new RuntimeException('ElevenLabs API key chưa được cấu hình trong .env (ELEVENLABS_API_KEY).');
        }

        $modelId = trim((string) config('services.elevenlabs.tts_model')) ?: 'eleven_multilingual_v2';
        $outputFormat = trim((string) config('services.elevenlabs.output_format')) ?: 'mp3_44100_128';

        $payload = [
            'text' => $text,
            'model_id' => $modelId,
            'voice_settings' => [
                'stability' => 0.5,
                'similarity_boost' => 0.75,
                'speed' => $this->resolveSpeedMultiplier($speedRate),
            ],
        ];

        $url = "https://api.elevenlabs.io/v1/text-to-speech/" . urlencode($providerVoiceId)
            . "?output_format=" . urlencode($outputFormat);

        $response = Http::withHeaders([
            'xi-api-key' => $apiKey,
            'Accept' => 'audio/mpeg',
            'Content-Type' => 'application/json',
        ])
            ->timeout(60)
            ->post($url, $payload);

        if (!$response->successful()) {
            $json = $response->json();
            $detail = is_array($json['detail'] ?? null)
                ? ($json['detail']['message'] ?? json_encode($json['detail']))
                : ($json['detail'] ?? $response->body());

            throw new RuntimeException("ElevenLabs TTS lỗi ({$response->status()}): {$detail}");
        }

        $bytes = $response->body();
        if ($bytes === '') {
            throw new RuntimeException('ElevenLabs trả về dữ liệu âm thanh rỗng.');
        }

        $bytesPerSecond = str_contains($outputFormat, '_64')
            ? 8000
            : (str_contains($outputFormat, '_192') ? 24000 : 16000);

        $durationSeconds = round(max(0.5, strlen($bytes) / $bytesPerSecond), 2);

        return [
            'audio_bytes' => $bytes,
            'mime_type' => 'audio/mpeg',
            'extension' => 'mp3',
            'duration_seconds' => $durationSeconds,
            'model_id' => $modelId,
        ];
    }
}

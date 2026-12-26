<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ResonaService
{
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * Lấy danh sách giọng nói khả dụng từ Resona API v2 (GET /api/v2/voices).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listVoices(int $maxVoices = 100): array
    {
        $apiKey = $this->requireApiKey();
        $baseUrl = $this->baseUrl();
        $collected = [];
        $nextPageToken = null;

        do {
            $query = [
                'page_size' => min(100, max(1, $maxVoices - count($collected))),
                'sort' => 'usage_count',
                'sort_direction' => 'desc',
            ];

            if ($nextPageToken !== null && $nextPageToken !== '') {
                $query['next_page_token'] = $nextPageToken;
            }

            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout(30)
                ->get("{$baseUrl}/api/v2/voices", $query);

            if (! $response->successful()) {
                throw new RuntimeException($this->formatErrorMessage($response->status(), $response->json(), $response->body()));
            }

            $json = $response->json();
            $voices = is_array($json['voices'] ?? null) ? $json['voices'] : [];
            foreach ($voices as $voice) {
                if (is_array($voice) && ! empty($voice['voice_id'])) {
                    $collected[] = $voice;
                }
            }

            $hasMore = (bool) ($json['has_more'] ?? false);
            $nextPageToken = is_string($json['next_page_token'] ?? null) ? $json['next_page_token'] : null;
        } while ($hasMore && $nextPageToken !== null && count($collected) < $maxVoices);

        return $collected;
    }

    /**
     * Tạo audio TTS qua Resona API v2 (POST /api/v2/text-to-speech + poll GET /api/v2/text-to-speech/{request_id}).
     *
     * @return array{audio_bytes: string, mime_type: string, extension: string, duration_seconds: float, request_id: string, source_audio_url: string}
     */
    public function synthesize(
        string $voiceId,
        string $text,
        ?string $language = null,
        ?string $speedRate = 'normal'
    ): array {
        $apiKey = $this->requireApiKey();
        $baseUrl = $this->baseUrl();
        $resolvedLanguage = in_array($language, ['vi', 'en'], true)
            ? $language
            : $this->defaultLanguage();

        $speed = match ($speedRate) {
            'slow' => 0.85,
            'fast' => 1.15,
            default => 1.0,
        };

        $payload = [
            'text' => $text,
            'voice_id' => $voiceId,
            'language' => $resolvedLanguage,
            'speed' => $speed,
        ];

        $submitResponse = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $submitResponse = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout(30)
                ->post("{$baseUrl}/api/v2/text-to-speech", $payload);

            if ($submitResponse->status() === 429 && $attempt < 3) {
                $retryAfter = (int) ($submitResponse->header('Retry-After') ?: 2);
                sleep(max(1, min(10, $retryAfter)));

                continue;
            }

            break;
        }

        if ($submitResponse === null || ! $submitResponse->successful()) {
            $status = $submitResponse ? $submitResponse->status() : 500;
            $json = $submitResponse ? $submitResponse->json() : null;
            $body = $submitResponse ? $submitResponse->body() : '';
            throw new RuntimeException($this->formatErrorMessage($status, $json, $body, $voiceId));
        }

        $submitJson = $submitResponse->json();
        $requestId = is_string($submitJson['request_id'] ?? null) ? $submitJson['request_id'] : '';
        if ($requestId === '') {
            throw new RuntimeException('Resona không trả về request_id cho tác vụ tạo giọng nói.');
        }

        $audioUrl = $this->pollResult($baseUrl, $apiKey, $requestId);

        $audioResponse = Http::timeout(60)->get($audioUrl);
        if (! $audioResponse->successful() || $audioResponse->body() === '') {
            throw new RuntimeException('Không thể tải file âm thanh từ Resona về hệ thống.');
        }

        $bytes = $audioResponse->body();
        $extension = $this->detectExtension($audioUrl);
        $mimeType = $extension === 'mp3' ? 'audio/mpeg' : 'audio/wav';
        $durationSeconds = $this->estimateDurationSeconds($bytes, $extension);

        return [
            'audio_bytes' => $bytes,
            'mime_type' => $mimeType,
            'extension' => $extension,
            'duration_seconds' => $durationSeconds,
            'request_id' => $requestId,
            'source_audio_url' => $audioUrl,
        ];
    }

    private function pollResult(string $baseUrl, string $apiKey, string $requestId): string
    {
        $maxAttempts = 45; // tối đa ~90 giây

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Accept' => 'application/json',
            ])
                ->timeout(30)
                ->get("{$baseUrl}/api/v2/text-to-speech/".urlencode($requestId));

            if (! $response->successful()) {
                if ($response->status() === 429 && $attempt < $maxAttempts) {
                    $retryAfter = (int) ($response->header('Retry-After') ?: 2);
                    sleep(max(1, min(10, $retryAfter)));

                    continue;
                }
                throw new RuntimeException($this->formatErrorMessage($response->status(), $response->json(), $response->body()));
            }

            $json = $response->json();
            $status = (string) ($json['status'] ?? '');

            if ($status === 'completed') {
                $audioUrls = is_array($json['audio_urls'] ?? null) ? $json['audio_urls'] : [];
                $firstUrl = is_string($audioUrls[0] ?? null) ? trim($audioUrls[0]) : '';
                if ($firstUrl === '') {
                    throw new RuntimeException('Resona hoàn tất nhưng không trả về URL âm thanh.');
                }

                return $firstUrl;
            }

            if ($status === 'failed') {
                $errorCode = (string) ($json['error_code'] ?? '');
                $errorText = (string) ($json['error'] ?? '');
                $detail = $errorText !== '' ? $errorText : ($errorCode !== '' ? $errorCode : 'Tạo giọng đọc thất bại.');
                throw new RuntimeException("Resona TTS thất bại: {$detail}");
            }

            sleep(2);
        }

        throw new RuntimeException('Resona TTS xử lý quá thời gian chờ. Vui lòng thử lại.');
    }

    private function detectExtension(string $audioUrl): string
    {
        $path = parse_url($audioUrl, PHP_URL_PATH);
        $ext = is_string($path) ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';

        return in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true) ? $ext : 'wav';
    }

    private function estimateDurationSeconds(string $bytes, string $extension): float
    {
        // Đọc byteRate trực tiếp từ header WAV RIFF nếu có
        if ($extension === 'wav' && strlen($bytes) > 44 && substr($bytes, 0, 4) === 'RIFF') {
            $unpacked = unpack('VbyteRate', substr($bytes, 28, 4));
            $byteRate = is_array($unpacked) ? (int) ($unpacked['byteRate'] ?? 0) : 0;
            if ($byteRate > 0) {
                return round(max(0.5, (strlen($bytes) - 44) / $byteRate), 2);
            }
        }

        $bytesPerSecond = $extension === 'mp3' ? 16000 : 48000;

        return round(max(0.5, strlen($bytes) / $bytesPerSecond), 2);
    }

    private function formatErrorMessage(int $httpStatus, mixed $json, string $rawBody, ?string $voiceId = null): string
    {
        $detail = is_array($json) && is_array($json['detail'] ?? null) ? $json['detail'] : null;
        $code = is_string($detail['status'] ?? null) ? $detail['status'] : '';
        $message = is_string($detail['message'] ?? null)
            ? $detail['message']
            : (is_string($json['message'] ?? null) ? $json['message'] : $rawBody);

        return match ($code) {
            'missing_authorization', 'invalid_token' => 'Token Resona API (RESONA_API_KEY) không hợp lệ hoặc đã hết hạn.',
            'insufficient_scope' => 'Token Resona API không đủ quyền cho API v2. Vui lòng cấp lại token v2 trên resona.live.',
            'email_not_verified' => 'Tài khoản Resona chưa xác minh email.',
            'insufficient_speech_credits' => 'Tài khoản Resona không đủ credit giọng nói.',
            'voice_not_found' => $voiceId ? "Giọng đọc ({$voiceId}) không tồn tại trên Resona." : 'Giọng đọc không tồn tại trên Resona.',
            'section_credit_limit_exceeded' => 'Đoạn văn bản nằm ngoài giới hạn cho phép của Resona (50–2.000 credit mỗi yêu cầu).',
            'unsupported_script' => 'Resona chỉ hỗ trợ văn bản chữ Latin (tiếng Việt và tiếng Anh).',
            'user_concurrency_limit' => 'Tài khoản Resona đang xử lý một tác vụ khác, vui lòng thử lại sau vài giây.',
            'rate_limited' => 'Resona đang giới hạn tần suất yêu cầu, vui lòng thử lại sau.',
            default => "Resona TTS lỗi ({$httpStatus}): {$message}",
        };
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.resona.base_url', 'https://resona.live'), '/');
    }

    private function apiKey(): string
    {
        return trim((string) config('services.resona.api_key'));
    }

    private function defaultLanguage(): string
    {
        $lang = trim((string) config('services.resona.default_language', 'vi'));

        return in_array($lang, ['vi', 'en'], true) ? $lang : 'vi';
    }

    private function requireApiKey(): string
    {
        $key = $this->apiKey();
        if ($key === '') {
            throw new RuntimeException('Resona API key chưa được cấu hình trong .env (RESONA_API_KEY).');
        }

        return $key;
    }
}

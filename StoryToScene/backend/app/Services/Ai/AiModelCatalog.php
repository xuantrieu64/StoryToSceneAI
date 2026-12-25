<?php

namespace App\Services\Ai;

use App\Models\AiModel;

/**
 * Danh mục chuẩn hóa các Provider/Driver & Model Preset theo từng tác vụ (No-Code Admin).
 * Đảm bảo khi đổi Provider/Driver trên UI, mã model kỹ thuật luôn đồng bộ hợp lệ với driver đó.
 */
final class AiModelCatalog
{
    /**
     * Danh sách driver chính thức và các tác vụ mỗi driver hỗ trợ.
     *
     * @return array<int, array{value: string, label: string, tasks: array<int, string>}>
     */
    public static function drivers(): array
    {
        return [
            [
                'value' => 'kie',
                'label' => 'Kie.ai (Nano Banana 3 & Gemini Omni Video)',
                'tasks' => [AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME, AiModel::TASK_VIDEO],
            ],
            [
                'value' => 'cloudflare',
                'label' => 'Cloudflare Workers AI (Flux 1 / Flux 2 / SDXL)',
                'tasks' => [AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME],
            ],
            [
                'value' => 'gemini',
                'label' => 'Google Gemini (Chat & Ảnh Multimodal)',
                'tasks' => [AiModel::TASK_CHAT, AiModel::TASK_PORTRAIT, AiModel::TASK_FRAME],
            ],
            [
                'value' => 'resona',
                'label' => 'Resona TTS v2 (Giọng nói)',
                'tasks' => [AiModel::TASK_TTS],
            ],
            [
                'value' => 'json2video',
                'label' => 'JSON2Video (Motion Economy & Ghép phim)',
                'tasks' => [AiModel::TASK_VIDEO, AiModel::TASK_EXPORT],
            ],
            [
                'value' => 'huggingface',
                'label' => 'Hugging Face Wan (Video I2V)',
                'tasks' => [AiModel::TASK_VIDEO],
            ],
            [
                'value' => 'heygen',
                'label' => 'HeyGen (Video & Lip-Sync)',
                'tasks' => [AiModel::TASK_VIDEO],
            ],
        ];
    }

    /**
     * Danh sách Model Preset theo từng `(task_type, driver_key)` để admin chọn không cần nhớ mã API.
     *
     * @return array<int, array{
     *   task_type: string,
     *   driver_key: string,
     *   model_code: string,
     *   display_name: string,
     *   tier: string|null,
     *   provider_cost_vnd: float,
     *   credits_per_unit: int,
     *   pricing_unit: string,
     *   description: string,
     *   config_json: array<string, mixed>|null
     * }>
     */
    public static function presets(): array
    {
        $imagePresetsFor = static function (string $taskType): array {
            return [
                [
                    'task_type' => $taskType,
                    'driver_key' => 'cloudflare',
                    'model_code' => '@cf/black-forest-labs/flux-2-dev',
                    'display_name' => 'Cloudflare Flux 2 Dev (Ảnh chân thực + Tham chiếu)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'Flux 2 Dev qua Cloudflare Workers AI, hỗ trợ gửi kèm ảnh nhân vật tham chiếu.',
                    'config_json' => [
                        'supports_reference_images' => true,
                        'max_reference_images' => 4,
                        'supports_aspect_ratio' => true,
                    ],
                ],
                [
                    'task_type' => $taskType,
                    'driver_key' => 'cloudflare',
                    'model_code' => '@cf/black-forest-labs/flux-1-schnell',
                    'display_name' => 'Cloudflare Flux 1 Schnell (Nhanh)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 50.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'Flux 1 Schnell tốc độ nhanh, phù hợp dựng nháp và khung hình cảnh.',
                    'config_json' => [
                        'supports_reference_images' => false,
                    ],
                ],
                [
                    'task_type' => $taskType,
                    'driver_key' => 'cloudflare',
                    'model_code' => '@cf/stabilityai/stable-diffusion-xl-base-1.0',
                    'display_name' => 'Cloudflare SDXL Base 1.0 (Đa phong cách)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'Stable Diffusion XL 1.0, hỗ trợ negative prompt và tỷ lệ khung hình.',
                    'config_json' => [
                        'supports_reference_images' => false,
                        'supports_aspect_ratio' => true,
                    ],
                ],
                [
                    'task_type' => $taskType,
                    'driver_key' => 'cloudflare',
                    'model_code' => '@cf/lykon/dreamshaper-8-lcm',
                    'display_name' => 'Cloudflare DreamShaper 8 LCM (Minh họa / Cổ trang)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'DreamShaper 8 LCM nhanh, phù hợp minh họa truyện, hoạt hình và cổ trang.',
                    'config_json' => [
                        'supports_reference_images' => false,
                        'supports_aspect_ratio' => true,
                    ],
                ],
                [
                    'task_type' => $taskType,
                    'driver_key' => 'kie',
                    'model_code' => 'nano-banana-3',
                    'display_name' => 'Kie Nano Banana 3 (Giữ mặt nhân vật)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 100.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'Nano Banana 3 qua Kie.ai, hỗ trợ tối đa 14 ảnh tham chiếu giữ đồng nhất nhân vật.',
                    'config_json' => [
                        'supports_reference_images' => true,
                        'max_reference_images' => 14,
                        'supports_aspect_ratio' => true,
                    ],
                ],
                [
                    'task_type' => $taskType,
                    'driver_key' => 'gemini',
                    'model_code' => 'gemini-3.1-flash-image',
                    'display_name' => 'Gemini 3.1 Flash Image (Multimodal Giữ mặt)',
                    'tier' => 'premium',
                    'provider_cost_vnd' => 180.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_clip',
                    'description' => 'Google Gemini Image Multimodal (yêu cầu Paid Tier / Prepay Google AI Studio).',
                    'config_json' => [
                        'supports_reference_images' => true,
                        'max_reference_images' => 4,
                        'supports_aspect_ratio' => true,
                    ],
                ],
            ];
        };

        return array_merge(
            [
                [
                    'task_type' => AiModel::TASK_CHAT,
                    'driver_key' => 'gemini',
                    'model_code' => 'gemini-3.1-flash-lite',
                    'display_name' => 'Gemini 3.1 Flash Lite (Nhanh · 500 lượt/ngày)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 15.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_turn',
                    'description' => 'Phản hồi nhanh, ổn định, hạn mức Free Tier cao (500 lượt/ngày). Khuyên dùng mặc định.',
                    'config_json' => ['is_free_test' => true],
                ],
                [
                    'task_type' => AiModel::TASK_CHAT,
                    'driver_key' => 'gemini',
                    'model_code' => 'gemini-3.5-flash-lite',
                    'display_name' => 'Gemini 3.5 Flash Lite (Dự phòng · 500 lượt/ngày)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 15.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_turn',
                    'description' => 'Model thế hệ 3.5 nhẹ, dùng làm dự phòng khi 3.1 bận (500 lượt/ngày).',
                    'config_json' => ['is_free_test' => true],
                ],
                [
                    'task_type' => AiModel::TASK_CHAT,
                    'driver_key' => 'gemini',
                    'model_code' => 'gemini-3.6-flash',
                    'display_name' => 'Gemini 3.6 Flash (Chất lượng cao · 20 lượt/ngày)',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 25.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_turn',
                    'description' => 'Phân tích kịch bản & bảng phân cảnh sâu hơn; hạn mức Free Tier 20 lượt/ngày.',
                    'config_json' => ['is_free_test' => true],
                ],
            ],
            $imagePresetsFor(AiModel::TASK_PORTRAIT),
            $imagePresetsFor(AiModel::TASK_FRAME),
            [
                [
                    'task_type' => AiModel::TASK_TTS,
                    'driver_key' => 'resona',
                    'model_code' => 'resona-tts-v2',
                    'display_name' => 'Resona TTS v2',
                    'tier' => null,
                    'provider_cost_vnd' => 90.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_1k_chars',
                    'description' => 'Tổng hợp giọng nói Tiếng Việt / Tiếng Anh đa cảm xúc.',
                    'config_json' => null,
                ],
                [
                    'task_type' => AiModel::TASK_VIDEO,
                    'driver_key' => 'json2video',
                    'model_code' => 'json2video-motion',
                    'display_name' => 'JSON2Video Economy',
                    'tier' => 'economy',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 2,
                    'pricing_unit' => 'per_second',
                    'description' => 'Chuyển động máy quay mượt từ khung hình Bước 6, giữ đúng thời lượng thoại (2 Điểm / giây).',
                    'config_json' => [
                        'is_free_test' => false,
                        'driver' => 'json2video_motion',
                        'supports_lip_sync' => false,
                        'exact_duration' => true,
                        'min_duration_seconds' => 2,
                        'max_duration_seconds' => 60,
                    ],
                ],
                [
                    'task_type' => AiModel::TASK_VIDEO,
                    'driver_key' => 'huggingface',
                    'model_code' => 'wan-2.1-i2v-free',
                    'display_name' => 'Wan 2.1 I2V',
                    'tier' => 'standard',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 2,
                    'pricing_unit' => 'per_second',
                    'description' => 'AI sinh chuyển động thật từ khung hình Bước 6 & motion prompt (2 Điểm / giây · tối đa 5s).',
                    'config_json' => [
                        'is_free_test' => false,
                        'driver' => 'huggingface_wan',
                        'supports_lip_sync' => false,
                        'exact_duration' => true,
                        'min_duration_seconds' => 3,
                        'max_duration_seconds' => 5,
                    ],
                ],
                [
                    'task_type' => AiModel::TASK_VIDEO,
                    'driver_key' => 'kie',
                    'model_code' => 'kie-gemini-omni-1-2',
                    'display_name' => 'Gemini Omni 1.2 Flash',
                    'tier' => 'economy',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 3,
                    'pricing_unit' => 'per_second',
                    'description' => 'Gemini Omni 1.2 Flash qua Kie.ai (360p, 3 Điểm / giây).',
                    'config_json' => [
                        'is_free_test' => false,
                        'driver' => 'kie_omni',
                        'supports_lip_sync' => false,
                        'exact_duration' => true,
                        'min_duration_seconds' => 3,
                        'max_duration_seconds' => 15,
                    ],
                ],
                [
                    'task_type' => AiModel::TASK_VIDEO,
                    'driver_key' => 'heygen',
                    'model_code' => 'heygen-v2',
                    'display_name' => 'HeyGen',
                    'tier' => 'premium',
                    'provider_cost_vnd' => 27.0,
                    'credits_per_unit' => 3,
                    'pricing_unit' => 'per_second',
                    'description' => 'Nhép môi & biểu cảm nhân vật nói chuyện (3 Điểm / giây).',
                    'config_json' => [
                        'driver' => 'heygen',
                        'supports_lip_sync' => true,
                        'exact_duration' => true,
                        'min_duration_seconds' => 3,
                        'max_duration_seconds' => 15,
                    ],
                ],
                [
                    'task_type' => AiModel::TASK_EXPORT,
                    'driver_key' => 'json2video',
                    'model_code' => 'json2video-assemble',
                    'display_name' => 'JSON2Video Ghép thành phẩm',
                    'tier' => 'economy',
                    'provider_cost_vnd' => 0.0,
                    'credits_per_unit' => 0,
                    'pricing_unit' => 'per_job',
                    'description' => 'Ghép các clip cú máy, lồng tiếng và phụ đề thành video hoàn chỉnh.',
                    'config_json' => [
                        'is_free_test' => true,
                        'driver' => 'json2video_assemble',
                        'supports_subtitles' => true,
                    ],
                ],
            ]
        );
    }

    /**
     * Tìm preset phù hợp cho `(task_type, driver_key)` (ưu tiên khớp `model_code`, không có thì lấy preset đầu của driver).
     *
     * @return array<string, mixed>|null
     */
    public static function resolvePreset(string $taskType, string $driverKey, ?string $modelCode = null): ?array
    {
        $task = strtolower(trim($taskType));
        $driver = strtolower(trim($driverKey));
        $code = $modelCode !== null ? trim($modelCode) : '';

        $candidates = array_values(array_filter(
            self::presets(),
            static fn (array $p): bool => $p['task_type'] === $task && $p['driver_key'] === $driver
        ));

        if ($candidates === []) {
            return null;
        }

        if ($code !== '') {
            foreach ($candidates as $preset) {
                if ($preset['model_code'] === $code) {
                    return $preset;
                }
            }
        }

        return $candidates[0];
    }

    /**
     * Kiểm tra mã model này có thuộc bất kỳ preset của driver khác (tránh lưu nhầm `nano-banana-3` cho `cloudflare`).
     */
    public static function belongsToDifferentDriver(string $driverKey, string $modelCode): bool
    {
        $driver = strtolower(trim($driverKey));
        $code = trim($modelCode);
        if ($code === '') {
            return false;
        }

        $matchedOwnDriver = false;
        $matchedOtherDriver = false;

        foreach (self::presets() as $preset) {
            if ($preset['model_code'] !== $code) {
                continue;
            }
            if ($preset['driver_key'] === $driver) {
                $matchedOwnDriver = true;
            } else {
                $matchedOtherDriver = true;
            }
        }

        return ! $matchedOwnDriver && $matchedOtherDriver;
    }
}

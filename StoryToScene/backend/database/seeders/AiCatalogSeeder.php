<?php

namespace Database\Seeders;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Seeder;

class AiCatalogSeeder extends Seeder
{
    /**
     * Đăng ký danh mục AI Provider và AI Model chuẩn cho từng tác vụ (chat, portrait, frame, tts, video, export).
     */
    public function run(): void
    {
        $gemini = AiProvider::updateOrCreate(
            ['provider_name' => 'gemini'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::where('task_type', AiModel::TASK_CHAT)->update(['is_default_for_task' => false]);

        AiModel::updateOrCreate(
            [
                'provider_id' => $gemini->id,
                'task_type' => AiModel::TASK_CHAT,
                'model_code' => 'gemini-3.1-flash-lite',
            ],
            [
                'display_name' => 'Gemini 3.1 Flash Lite (Nhanh · 500 lượt/ngày)',
                'model_type' => 'chat',
                'driver_key' => 'gemini',
                'is_default_for_task' => true,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 15.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_turn',
                'config_json' => [
                    'is_free_test' => true,
                    'description' => 'Phản hồi nhanh, ổn định cho phân tích truyện, kịch bản và lập phân cảnh (500 lượt Free/ngày).',
                ],
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $gemini->id,
                'task_type' => AiModel::TASK_CHAT,
                'model_code' => 'gemini-3.5-flash-lite',
            ],
            [
                'display_name' => 'Gemini 3.5 Flash Lite (Dự phòng · 500 lượt/ngày)',
                'model_type' => 'chat',
                'driver_key' => 'gemini',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 15.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_turn',
                'config_json' => [
                    'is_free_test' => true,
                    'description' => 'Model dự phòng khi model chính quá tải tạm thời (500 lượt Free/ngày).',
                ],
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $gemini->id,
                'task_type' => AiModel::TASK_CHAT,
                'model_code' => 'gemini-3.6-flash',
            ],
            [
                'display_name' => 'Gemini 3.6 Flash (Chất lượng cao · 20 lượt/ngày)',
                'model_type' => 'chat',
                'driver_key' => 'gemini',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 25.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_turn',
                'config_json' => [
                    'is_free_test' => true,
                    'description' => 'Phân tích kịch bản & bảng phân cảnh chi tiết hơn; giới hạn Free Tier 20 lượt/ngày.',
                ],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $gemini->id,
                'task_type' => AiModel::TASK_FRAME,
                'model_code' => 'gemini-3.1-flash-image',
            ],
            [
                'display_name' => 'Gemini Multimodal Image (Giữ mặt nhân vật)',
                'model_type' => 'image',
                'driver_key' => 'gemini',
                'is_default_for_task' => false,
                'tier' => 'premium',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 180.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'supports_reference_images' => true,
                    'max_reference_images' => 4,
                    'supports_aspect_ratio' => true,
                ],
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $cloudflare = AiProvider::updateOrCreate(
            ['provider_name' => 'cloudflare'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $cloudflare->id,
                'task_type' => AiModel::TASK_FRAME,
                'model_code' => '@cf/black-forest-labs/flux-1-schnell',
            ],
            [
                'display_name' => 'Cloudflare Flux 1 Schnell',
                'model_type' => 'image',
                'driver_key' => 'cloudflare',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 50.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'supports_reference_images' => false,
                ],
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $cloudflare->id,
                'task_type' => AiModel::TASK_PORTRAIT,
                'model_code' => '@cf/black-forest-labs/flux-2-dev',
            ],
            [
                'display_name' => 'Cloudflare Flux 2 Dev (Hỗ trợ ảnh tham chiếu)',
                'model_type' => 'image',
                'driver_key' => 'cloudflare',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'is_free_test' => false,
                    'supports_reference_images' => true,
                    'max_reference_images' => 4,
                    'supports_aspect_ratio' => true,
                ],
                'is_active' => true,
                'sort_order' => 4,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $cloudflare->id,
                'task_type' => AiModel::TASK_PORTRAIT,
                'model_code' => '@cf/black-forest-labs/flux-1-schnell',
            ],
            [
                'display_name' => 'Cloudflare Flux 1 Schnell (Nhanh)',
                'model_type' => 'image',
                'driver_key' => 'cloudflare',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 50.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'supports_reference_images' => false,
                ],
                'is_active' => true,
                'sort_order' => 5,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $cloudflare->id,
                'task_type' => AiModel::TASK_FRAME,
                'model_code' => '@cf/black-forest-labs/flux-2-dev',
            ],
            [
                'display_name' => 'Cloudflare Flux 2 Dev (Hỗ trợ ảnh tham chiếu)',
                'model_type' => 'image',
                'driver_key' => 'cloudflare',
                'is_default_for_task' => true,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'is_free_test' => false,
                    'supports_reference_images' => true,
                    'max_reference_images' => 4,
                    'supports_aspect_ratio' => true,
                ],
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $resona = AiProvider::updateOrCreate(
            ['provider_name' => 'resona'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $resona->id,
                'model_code' => 'resona-tts-v2',
            ],
            [
                'display_name' => 'Resona TTS v2',
                'model_type' => 'tts',
                'task_type' => AiModel::TASK_TTS,
                'driver_key' => 'resona',
                'is_default_for_task' => true,
                'tier' => null,
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 90.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_1k_chars',
                'config_json' => null,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $json2video = AiProvider::updateOrCreate(
            ['provider_name' => 'json2video'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $json2video->id,
                'model_code' => 'json2video-motion',
            ],
            [
                'display_name' => 'JSON2Video Economy',
                'model_type' => 'video',
                'task_type' => AiModel::TASK_VIDEO,
                'driver_key' => 'json2video',
                'is_default_for_task' => true,
                'tier' => 'economy',
                'credits_per_unit' => 2,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_second',
                'config_json' => [
                    'is_free_test' => false,
                    'driver' => 'json2video_motion',
                    'supports_lip_sync' => false,
                    'exact_duration' => true,
                    'min_duration_seconds' => 2,
                    'max_duration_seconds' => 60,
                    'description' => 'Chuyển động máy quay mượt từ khung hình Bước 6, giữ đúng thời lượng thoại (2 Điểm / giây).',
                ],
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $json2video->id,
                'model_code' => 'json2video-assemble',
            ],
            [
                'display_name' => 'JSON2Video Ghép thành phẩm',
                'model_type' => 'assemble',
                'task_type' => AiModel::TASK_EXPORT,
                'driver_key' => 'json2video',
                'is_default_for_task' => true,
                'tier' => 'economy',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_job',
                'config_json' => [
                    'is_free_test' => true,
                    'driver' => 'json2video_assemble',
                    'supports_subtitles' => true,
                ],
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        $huggingface = AiProvider::updateOrCreate(
            ['provider_name' => 'huggingface'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $huggingface->id,
                'model_code' => 'wan-2.1-i2v-free',
            ],
            [
                'display_name' => 'Wan 2.1 I2V',
                'model_type' => 'video',
                'task_type' => AiModel::TASK_VIDEO,
                'driver_key' => 'huggingface',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 2,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_second',
                'config_json' => [
                    'is_free_test' => false,
                    'driver' => 'huggingface_wan',
                    'supports_lip_sync' => false,
                    'exact_duration' => true,
                    'min_duration_seconds' => 3,
                    'max_duration_seconds' => 5,
                    'description' => 'AI sinh chuyển động thật từ khung hình Bước 6 & motion prompt (2 Điểm / giây · tối đa 5s).',
                ],
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        $kie = AiProvider::updateOrCreate(
            ['provider_name' => 'kie'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $kie->id,
                'task_type' => AiModel::TASK_PORTRAIT,
                'model_code' => 'nano-banana-3',
            ],
            [
                'display_name' => 'Kie Nano Banana 3',
                'model_type' => 'image',
                'driver_key' => 'kie',
                'is_default_for_task' => true,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 100.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'supports_reference_images' => true,
                    'max_reference_images' => 14,
                    'supports_aspect_ratio' => true,
                ],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $kie->id,
                'task_type' => AiModel::TASK_FRAME,
                'model_code' => 'nano-banana-3',
            ],
            [
                'display_name' => 'Kie Nano Banana 3 (Giữ mặt nhân vật)',
                'model_type' => 'image',
                'driver_key' => 'kie',
                'is_default_for_task' => false,
                'tier' => 'standard',
                'credits_per_unit' => 0,
                'provider_cost_vnd' => 100.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_clip',
                'config_json' => [
                    'supports_reference_images' => true,
                    'max_reference_images' => 14,
                    'supports_aspect_ratio' => true,
                ],
                'is_active' => true,
                'sort_order' => 4,
            ]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $kie->id,
                'model_code' => 'kie-gemini-omni-1-2',
            ],
            [
                'display_name' => 'Gemini Omni 1.2 Flash',
                'model_type' => 'video',
                'task_type' => AiModel::TASK_VIDEO,
                'driver_key' => 'kie',
                'is_default_for_task' => false,
                'tier' => 'economy',
                'credits_per_unit' => 3,
                'provider_cost_vnd' => 0,
                'margin_pct' => null,
                'pricing_unit' => 'per_second',
                'config_json' => [
                    'is_free_test' => false,
                    'driver' => 'kie_omni',
                    'supports_lip_sync' => false,
                    'exact_duration' => true,
                    'min_duration_seconds' => 3,
                    'max_duration_seconds' => 15,
                    'description' => 'Gemini Omni 1.2 Flash qua Kie.ai (360p, 3 Điểm / giây).',
                ],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );

        $heygen = AiProvider::updateOrCreate(
            ['provider_name' => 'heygen'],
            ['is_active' => true, 'health_status' => AiProvider::HEALTH_OK]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $heygen->id,
                'model_code' => 'heygen-v2',
            ],
            [
                'display_name' => 'HeyGen',
                'model_type' => 'video',
                'task_type' => AiModel::TASK_VIDEO,
                'driver_key' => 'heygen',
                'is_default_for_task' => false,
                'tier' => 'premium',
                'credits_per_unit' => 3,
                'provider_cost_vnd' => 27.00,
                'margin_pct' => null,
                'pricing_unit' => 'per_second',
                'config_json' => [
                    'driver' => 'heygen',
                    'supports_lip_sync' => true,
                    'exact_duration' => true,
                    'min_duration_seconds' => 3,
                    'max_duration_seconds' => 15,
                    'description' => 'Nhép môi & biểu cảm nhân vật nói chuyện (3 Điểm / giây).',
                ],
                'is_active' => true,
                'sort_order' => 4,
            ]
        );
    }
}

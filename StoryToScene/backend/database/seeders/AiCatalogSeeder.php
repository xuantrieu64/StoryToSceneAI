<?php

namespace Database\Seeders;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Seeder;

class AiCatalogSeeder extends Seeder
{
    /**
     * Đăng ký danh mục AI Provider và AI Model chuẩn cho tạo ảnh (Cloudflare) và lồng tiếng (Resona).
     */
    public function run(): void
    {
        $cloudflare = AiProvider::updateOrCreate(
            ['provider_name' => 'cloudflare'],
            ['is_active' => true]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $cloudflare->id,
                'model_code' => '@cf/black-forest-labs/flux-1-schnell',
            ],
            [
                'display_name' => 'Cloudflare Flux 1 Schnell',
                'model_type' => 'image',
                'tier' => 'standard',
                'credits_per_unit' => 1,
                'is_active' => true,
            ]
        );

        $resona = AiProvider::updateOrCreate(
            ['provider_name' => 'resona'],
            ['is_active' => true]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $resona->id,
                'model_code' => 'resona-tts-v2',
            ],
            [
                'display_name' => 'Resona TTS v2',
                'model_type' => 'tts',
                'tier' => null,
                'credits_per_unit' => 1,
                'is_active' => true,
            ]
        );

        $heygen = AiProvider::updateOrCreate(
            ['provider_name' => 'heygen'],
            ['is_active' => true]
        );

        AiModel::updateOrCreate(
            [
                'provider_id' => $heygen->id,
                'model_code' => 'heygen-v2',
            ],
            [
                'display_name' => 'HeyGen Image-to-Video v2',
                'model_type' => 'video',
                'tier' => 'standard',
                'credits_per_unit' => 10,
                'is_active' => true,
            ]
        );
    }
}

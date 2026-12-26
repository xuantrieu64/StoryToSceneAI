<?php

namespace Database\Seeders;

use App\Models\TtsVoice;
use Illuminate\Database\Seeder;

class TtsVoiceSeeder extends Seeder
{
    /**
     * Seed danh mục giọng đọc ElevenLabs (hỗ trợ đa ngôn ngữ vi / en qua eleven_multilingual_v2).
     */
    public function run(): void
    {
        $voices = [
            [
                'provider_voice_id' => 'boboPQW0b3Y9xmqOo5zd',
                'label' => 'Bảo Miền Nam',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/boboPQW0b3Y9xmqOo5zd/generated_audio/f5cabffc-b8fe-45a9-84c8-18533cb68578.mp3',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'LwNTIixcmmwKpXuwTwwi',
                'label' => 'Nghĩa Miền Bắc',
                'gender' => 'neutral',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/LwNTIixcmmwKpXuwTwwi/generated_audio/4474c1f7-894e-428e-847c-feafbdb90100.mp3',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'IjqvV6qpqjM3xFBLOI2w',
                'label' => 'Nhi Miền Bắc',
                'gender' => 'neutral',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/IjqvV6qpqjM3xFBLOI2w/generated_audio/6445338a-d927-408c-ad8a-75d0f5f35190.mp3',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'xt61CxSOhWLIxYrEfE6j',
                'label' => 'Huyền Miền Nam',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/xt61CxSOhWLIxYrEfE6j/generated_audio/b3c9980e-3c2e-4b52-b833-ed1e7d843e96.mp3',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'G0yQVMb8rZ6xqPUSgy8R',
                'label' => 'Hoàng Miền Nam',
                'gender' => 'male',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/G0yQVMb8rZ6xqPUSgy8R/generated_audio/5b571579-3cc7-4b10-b89a-2f53c4cab2fb.mp3',
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'GbEl3umuBk8Z66KEWTSZ',
                'label' => 'Văn Quyết Miền Bắc',
                'gender' => 'neutral',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/GbEl3umuBk8Z66KEWTSZ/generated_audio/e4e5db74-17b6-4abd-bf1e-c20352868890.mp3',
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => '2vIH7c6PM2AOgfgVbp23',
                'label' => 'Minh Quân Miền Bắc',
                'gender' => 'neutral',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/2vIH7c6PM2AOgfgVbp23/generated_audio/07f482c4-d23d-4719-b8ac-abca3e1ff0cc.mp3',
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'xPfs3pUsuqpP7ZgKbM7u',
                'label' => 'Hương Miền Nam',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://img.resona.live/voice-previews/xPfs3pUsuqpP7ZgKbM7u/generated_audio/db413967-dc06-41bc-b8e2-3a14d8cf5a61.mp3',
                'sort_order' => 8,
                'is_active' => true,
            ],
        ];

        foreach ($voices as $voice) {
            TtsVoice::updateOrCreate(
                ['provider_voice_id' => $voice['provider_voice_id']],
                $voice
            );
        }
    }
}

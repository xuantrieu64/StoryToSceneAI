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
                'provider_voice_id' => 'N2lVS1w4EtoT3dr4eOWO',
                'label' => 'Người dẫn chuyện (Callum)',
                'gender' => 'neutral',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/N2lVS1w4EtoT3dr4eOWO/ac833bd8-ffda-4938-9ebc-b0f99ca25481.mp3',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => '21m00Tcm4TlvDq8ikWAM',
                'label' => 'Nữ dịu dàng (Rachel)',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/21m00Tcm4TlvDq8ikWAM/df6788f9-5c96-470d-8312-aab3b3d8f50a.mp3',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'EXAVITQu4vr4xnSDxMaL',
                'label' => 'Nữ trẻ trung (Sarah)',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/EXAVITQu4vr4xnSDxMaL/01a3e33c-6e99-4ee7-8543-ff2216a32186.mp3',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => '9BWtsMINqrJLrRacOk9x',
                'label' => 'Nữ truyền cảm (Aria)',
                'gender' => 'female',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/9BWtsMINqrJLrRacOk9x/405766b8-1f4e-4d3c-ab1f-f2a50d922b8a.mp3',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'XB0fDUnXU5powFXDhCwa',
                'label' => 'Nữ trưởng thành (Charlotte)',
                'gender' => 'female',
                'language' => 'en',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/XB0fDUnXU5powFXDhCwa/942356dc-f10d-4d89-bda5-4f8505ee038b.mp3',
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'pNInz6obpgDQGcFmaJgB',
                'label' => 'Nam trầm ấm (Adam)',
                'gender' => 'male',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/pNInz6obpgDQGcFmaJgB/d65d18c7-783e-46bc-a6ef-5b63274e5c8e.mp3',
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'ErXwobaYiN019PkySvjV',
                'label' => 'Nam trẻ trung (Antoni)',
                'gender' => 'male',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/ErXwobaYiN019PkySvjV/38d8f8f0-1122-4333-9911-223344556677.mp3',
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'TxGEqnHWrfWFTfGW9XjX',
                'label' => 'Nam dẫn chuyện (Josh)',
                'gender' => 'male',
                'language' => 'en',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/TxGEqnHWrfWFTfGW9XjX/47de9a7e-773a-42a8-b410-480b45689021.mp3',
                'sort_order' => 8,
                'is_active' => true,
            ],
            [
                'provider_voice_id' => 'VR6AewLTigWG4xSOukaG',
                'label' => 'Nam lớn tuổi (Arnold)',
                'gender' => 'male',
                'language' => 'vi',
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/premade/voices/VR6AewLTigWG4xSOukaG/4eb70793-7745-419c-96f3-21417488a787.mp3',
                'sort_order' => 9,
                'is_active' => true,
            ],
            
            [
                'provider_voice_id' => 'ueSxRO0nLF1bj93J2hVt', // Bắt buộc, không trùng (unique)
                'label' => 'Nam Triều',      // Tên hiển thị trong dropdown frontend
                'gender' => 'female',                       // 'female' | 'male' | 'neutral'
                'language' => 'vi',                         // 'vi' hoặc 'en' (ưu tiên xếp lên trước theo ngôn ngữ dự án)
                'preview_url' => 'https://storage.googleapis.com/eleven-public-prod/database/workspace/9cfc9cdb092a4e24bc3788ea01cd647f/voices/CNrmeY3b5ryfO4WKIKMJ/NHQZMpmpzhlaRDWl2T4D.mp3', // Link nghe thử (có thể để null nếu chưa có)
                'sort_order' => 10,                         // Thứ tự hiển thị
                'is_active' => true,                        // true mới hiện ở dropdown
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

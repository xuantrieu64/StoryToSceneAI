<?php

namespace Database\Seeders;

use App\Models\StorytellingStyle;
use App\Models\VisualStyle;
use Illuminate\Database\Seeder;

class StyleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $visualStyles = [
            [
                'name' => 'Cổ trang Việt Nam',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797487444/storytoscene/visual-styles/jocnalqupln43o25nwoz.webp',
                'description' => 'Phong cách điện ảnh cổ trang Việt Nam chân thực với chất liệu Việt phục thêu tinh xảo, kiến trúc mái ngói gỗ cổ kính, ánh nắng chiều vàng ấm và chiều sâu khung hình giàu chất thơ.',
                'style_prompt' => 'Cinematic Vietnamese historical drama film still, photorealistic live-action aesthetic, authentic traditional ancient Vietnam atmosphere, richly textured embroidered silk and woven dark linen historical attire, weathered stone and ancient curved-tile wooden pagoda architecture softly blurred in the background, warm golden-hour sunlight with natural rim lighting, dappled foliage shadows, earthy filmic color grading with deep crimson, muted indigo, warm gold, and mossy green tones, shallow depth of field, 35mm anamorphic lens, poetic sunlit haze, subtle natural film grain, ultra-detailed skin and fabric textures, high-budget cinema photography',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Cyberpunk Neon',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797486469/storytoscene/visual-styles/lk1d1cxiivmgvzf9mjfj.webp',
                'description' => 'Phong cách minh họa kỹ thuật số Cyberpunk sắc nét với ánh đèn neon hồng - xanh rực rỡ, hiệu ứng mưa đêm phản chiếu trên bề mặt ướt và bầu không khí đô thị tương lai đầy cuốn hút.',
                'style_prompt' => 'Semi-realistic cyberpunk digital art illustration, cinematic sci-fi concept art aesthetic, rain-drenched futuristic neon metropolis atmosphere at night, vibrant glowing magenta, hot pink, and electric cyan neon lighting against deep midnight shadows, strong luminous rim lights, glistening wet textures and glossy reflections on rain-slicked surfaces, misty atmospheric haze with falling rain streaks, glowing holographic displays and neon bokeh in the background, polished painterly brushwork with ultra-detailed rendering, dramatic high-contrast color grading, cinematic depth of field',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Hoạt hình 3D Điện ảnh',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797485839/storytoscene/visual-styles/qklfx6hjegvrk9mhjfw3.webp',
                'description' => 'Phong cách hoạt hình 3D điện ảnh sống động với tạo hình nhân vật giàu biểu cảm, chất liệu vải và lông mềm mại, bảng màu tươi sáng cùng ánh nắng ấm áp đầy cảm xúc.',
                'style_prompt' => 'High-end 3D CGI animated feature film still, modern stylized 3D animation aesthetic, expressive appealing character proportions with large glossy eyes and soft subsurface scattering on skin, finely detailed sculpted hair, fluffy fur, and tactile woven fabric textures, warm golden-hour sunlight with soft glowing rim lighting, vibrant harmonious color palette, dreamy atmospheric haze and lush scenic depth, cinematic shallow depth of field, global illumination, film-grade 3D rendering, heartwarming whimsical adventure mood, ultra-polished studio animation quality',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Điện ảnh người thật',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797487444/storytoscene/visual-styles/jocnalqupln43o25nwoz.webp',
                'description' => 'Phong cách phim điện ảnh người thật (Live-Action) quay bằng ống kính 35mm, giữ nguyên kết cấu da tự nhiên, ánh sáng chân thực như phim điện ảnh hiện đại.',
                'style_prompt' => 'Photorealistic live-action cinema film still, real human actor with natural skin pores, subtle natural blemishes, and lifelike eyes, shot on ARRI Alexa Mini LF with 35mm anamorphic prime lens, natural candid lighting, realistic fabric and hair textures, shallow depth of field, true-to-life cinematic color grading, subtle organic film grain, no CGI, no 3D render, no illustration, no cartoon',
                'sort_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($visualStyles as $item) {
            VisualStyle::query()->firstOrCreate(
                ['name' => $item['name']],
                $item
            );
        }

        $storytellingStyles = [
            [
                'name' => 'Ngôn tình lãng mạn',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797488159/storytoscene/storytelling-styles/zjte8pqshzbshtttoszu.webp',
                'description' => 'Phong cách kể chuyện dịu dàng, giàu chất thơ và cảm xúc sâu lắng, tập trung khắc họa rung động nội tâm, ánh mắt và những khoảnh khắc ngọt ngào đầy lưu luyến.',
                'narration_prompt' => 'Adopt a tender, lyrical, and deeply romantic storytelling style. Use poetic, evocative language rich in sensory imagery—such as soft twilight, drifting petals, subtle gestures, and unspoken glances—to build emotional intimacy. Maintain a slow, unhurried pacing that lingers on inner feelings, heartfelt longing, and quiet emotional tension. Blend gentle third-person narration with intimate emotional depth, crafting smooth, rhythmic sentences suited for a warm, expressive voiceover that leaves a lasting, bittersweet resonance.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Hài hước dí dỏm',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797488030/storytoscene/storytelling-styles/rnjwrjej9zoropi9anu2.webp',
                'description' => 'Phong cách kể chuyện vui nhộn, lém lỉnh với nhịp điệu nhanh, tràn đầy năng lượng, khai thác khéo léo các tình huống dở khóc dở cười và phản ứng hài hước của nhân vật.',
                'narration_prompt' => 'Adopt a lively, witty, and lighthearted comedic storytelling style. Use snappy, energetic phrasing, playful exaggeration, and sharp comedic timing to highlight absurd mishaps, mischievous antics, and hilarious character reactions. Keep the pacing brisk and bouncy with punchy short sentences, cheeky narrator asides, and humorous contrasts that build laugh-out-loud momentum. Craft dynamic, conversational lines ideal for an animated, upbeat voiceover that keeps audiences entertained and smiling from start to finish.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Hành động kịch tính',
                'image_url' => 'https://res.cloudinary.com/dpq6tyosc/image/upload/v1797488527/storytoscene/storytelling-styles/jljkkrgv8vmieipbwbbt.webp',
                'description' => 'Phong cách kể chuyện dồn dập, nghẹt thở và đậm chất điện ảnh hành động, dẫn dắt người xem qua những pha rượt đuổi, đối đầu sinh tử với nhịp độ nhanh đầy kích thích.',
                'narration_prompt' => 'Adopt a high-octane, intense, and adrenaline-pumping action-thriller storytelling style. Use sharp, punchy sentences, urgent active verbs, and visceral sensory details—such as roaring explosions, split-second decisions, and relentless danger—to convey high-stakes tension. Maintain a fast, breathless pace with rapid dramatic beats and suspenseful momentum that keep audiences on the edge of their seats. Deliver gritty, cinematic lines tailored for a bold, urgent, and commanding voiceover.',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($storytellingStyles as $item) {
            StorytellingStyle::query()->firstOrCreate(
                ['name' => $item['name']],
                $item
            );
        }
    }
}

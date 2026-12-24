<?php

namespace Database\Seeders;

use App\Models\StorytellingStyle;
use App\Models\VisualStyle;
use Illuminate\Database\Seeder;

class AnKheTraVangStyleSeeder extends Seeder
{
    /**
     * Seed phong cách hình ảnh và phong cách kể chuyện (không kèm ảnh mẫu) phù hợp cho truyện cổ tích "Ăn khế trả vàng".
     */
    public function run(): void
    {
        VisualStyle::query()->updateOrCreate(
            ['name' => 'Cổ tích dân gian Việt Nam'],
            [
                'image_url' => null,
                'image_public_id' => null,
                'description' => 'Phong cách minh họa điện ảnh cổ tích dân gian Việt Nam ấm áp, mộc mạc với mái nhà tranh vách đất, cây khế sai trĩu quả vàng ươm, túi vải thô ba gang, biển đảo kỳ vĩ và ánh nắng hoàng hôn rực rỡ.',
                'style_prompt' => 'Vietnamese folk fairy tale cinematic illustration, warm painterly storybook realism inspired by traditional Vietnamese village aesthetics, thatched bamboo cottage, lush green starfruit tree heavy with glowing golden-yellow starfruits, handwoven coarse indigo and brown hemp rustic peasant tunic, weathered straw hat, mystical emerald ocean waves and glittering golden cave island bathed in warm amber sunset rays, soft atmospheric mist, dappled tropical sunlight through foliage, rich warm earthy palette with golden amber, emerald green, terracotta, and warm sepia tones, 35mm cinematic framing, expressive natural faces, subtle painterly texture, high-detail storybook film still, no modern objects, no text, no watermark',
                'sort_order' => 5,
                'is_active' => true,
            ]
        );

        StorytellingStyle::query()->updateOrCreate(
            ['name' => 'Cổ tích dân gian truyền cảm'],
            [
                'image_url' => null,
                'image_public_id' => null,
                'description' => 'Phong cách kể chuyện cổ tích dân gian Việt Nam mộc mạc, truyền cảm và giàu tính nhân văn, cân bằng giữa sự hiền hậu của người em, lòng tham của người anh và phép màu kỳ diệu mang thông điệp "ở hiền gặp lành".',
                'narration_prompt' => 'Adopt a warm, timeless, and heartfelt Vietnamese folktale narration style ("ngày xửa ngày xưa" oral storytelling cadence). Contrast gentle humility and quiet diligence with greedy impatience and dramatic consequences without preaching overtly—let visual details (a weathered straw hut, ripe golden starfruits, a three-span cloth bag vs. an oversized twelve-span sack, wind rushing over endless waves) carry the moral weight of "kindness brings fortune, greed brings ruin". Use rhythmic, breathable sentences with natural pauses (...), vivid sensory phrasing, and clear pacing: warm nostalgic opening, tense mystical flight over vast sea, dramatic greed climax, and a lingering bittersweet moral echo ideal for an expressive, soothing folk-storyteller voiceover.',
                'sort_order' => 4,
                'is_active' => true,
            ]
        );
    }
}

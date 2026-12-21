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
                'name' => 'Điện ảnh thực tế (Realistic Cinema)',
                'description' => 'Ánh sáng điện ảnh sâu khối, tông màu phim nhựa 35mm, bố cục giàu chiều sâu trường ảnh.',
                'style_prompt' => 'Photorealistic 35mm cinema still, anamorphic lens, dramatic volumetric lighting, rich film grain, shallow depth of field, natural skin textures, cohesive color grading',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Anime 2D Nhật Bản',
                'description' => 'Nét vẽ anime sắc nét, ánh sáng rực rỡ mang hơi hướng phim hoạt hình điện ảnh.',
                'style_prompt' => 'High-budget Japanese 2D anime film art style, clean crisp lineart, cel shading with luminous rim light, Makoto Shinkai inspired atmospheric skies, vibrant color harmony',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Hoạt hình 3D Pixar',
                'description' => 'Tạo hình nhân vật 3D mềm mại, biểu cảm sinh động, ánh sáng ấm áp thân thiện.',
                'style_prompt' => '3D stylized animation film render, expressive character proportions, soft subsurface scattering, warm global illumination, tactile fabric and environment materials',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Tranh thủy mặc cổ trang',
                'description' => 'Hơi thở tranh mực tàu phương Đông, sương khói bảng lảng, phù hợp tiên hiệp và lịch sử.',
                'style_prompt' => 'Traditional East Asian ink wash and watercolor illustration, textured rice paper background, flowing calligraphy brushwork, misty mountains, muted jade and gold accents',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'name' => 'Webtoon / Manhwa Hiện đại',
                'description' => 'Nét vẽ truyện tranh kỹ thuật số sắc sảo, tương phản mạnh, hợp nhịp truyện ngắn.',
                'style_prompt' => 'Modern Korean webtoon digital illustration, sharp expressive eyes, clean ink outlines, dramatic panel lighting, stylish contemporary outfits, rich gradient shadows',
                'sort_order' => 5,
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
                'name' => 'Điện ảnh kịch tính',
                'description' => 'Nhịp phim dồn dập, mở cảnh trực diện cao trào, lời thoại cô đọng giàu xung đột.',
                'narration_prompt' => 'Kể chuyện theo phong cách điện ảnh kịch tính: mở đầu trực diện vào xung đột, cắt cảnh nhanh theo nhịp cao trào, giữ lời thoại ngắn gọn sắc bén và mô tả hành động thị giác rõ nét.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Tự sự giàu cảm xúc',
                'description' => 'Giọng dẫn trầm lắng, ưu tiên nội tâm nhân vật, hình ảnh ẩn dụ tinh tế.',
                'narration_prompt' => 'Kể chuyện tự sự sâu lắng, giàu chất thơ và chiều sâu tâm lý. Dùng lời dẫn truyền cảm kết hợp khoảng lặng thị giác để khắc họa cảm xúc nhân vật.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Trinh thám & Hồi hộp',
                'description' => 'Nhịp chậm có chủ đích, gieo manh mối từng cảnh và giữ bí ẩn đến phút chót.',
                'narration_prompt' => 'Kể chuyện trinh thám căng thẳng: thiết lập bầu không khí bí ẩn, rải chi tiết manh mối qua góc máy cận cảnh, tiết chế tiết lộ thông tin để giữ nhịp hồi hộp.',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Huyền huyễn & Sử thi',
                'description' => 'Khẩu khí hào sảng, mô tả đại cảnh kỳ vĩ, cao trào chiến đấu hoặc biến cố định mệnh.',
                'narration_prompt' => 'Kể chuyện theo nhịp sử thi hùng tráng: xây dựng không gian kỳ vĩ, lời dẫn trang trọng khí thế, nhấn mạnh các khoảnh khắc bùng nổ sức mạnh và bước ngoặt số phận.',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'name' => 'Đời thường & Hài hước',
                'description' => 'Nhịp nhanh tươi sáng, đối thoại tự nhiên dí dỏm, phù hợp video ngắn giải trí.',
                'narration_prompt' => 'Kể chuyện đời thường dí dỏm với tiết tấu linh hoạt, đối thoại gần gũi tự nhiên, tận dụng biểu cảm phóng đại và các cú twist nhẹ cuối mỗi phân cảnh.',
                'sort_order' => 5,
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

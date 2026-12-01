<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\User;
use App\Support\Slug;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dữ liệu ban đầu cho chuyên mục "Góc điện ảnh & Kinh nghiệm chuyển thể".
 * Chạy lại an toàn: cập nhật theo slug, không tạo bản trùng.
 *
 *   php artisan db:seed --class=BlogSeeder
 */
class BlogSeeder extends Seeder
{
    private const CONTENT_DIR = __DIR__.'/content/blog';

    public function run(): void
    {
        $this->copyImages();

        $author = User::query()->firstOrCreate(
            ['email' => 'bien-tap@storytoscene.local'],
            // Tài khoản chỉ dùng làm "tác giả" hiển thị; mật khẩu ngẫu nhiên, vai trò user (không đăng nhập quản trị được).
            ['name' => 'Ban biên tập StoryToScene', 'password' => Str::password(40)],
        );

        $categories = collect([
            ['name' => 'Kỹ thuật biên kịch', 'description' => 'Chuyển thể, cấu trúc và viết thoại cho kịch bản phim ngắn.'],
            ['name' => 'Đạo diễn & Visual', 'description' => 'Phong cách hình ảnh, góc máy, ánh sáng và ngôn ngữ điện ảnh.'],
            ['name' => 'Tiền kỳ & Xuất bản', 'description' => 'Định dạng kịch bản, phân cảnh và chuẩn bị hồ sơ sản xuất, dự thi.'],
            ['name' => 'AI trong sáng tạo phim', 'description' => 'Ứng dụng AI vào quy trình viết, thiết kế nhân vật và tiền kỳ.'],
        ])->mapWithKeys(fn (array $c) => [
            $c['name'] => BlogCategory::query()->updateOrCreate(['slug' => Slug::make($c['name'])], $c),
        ]);

        foreach ($this->posts() as $data) {
            $content = (string) file_get_contents(self::CONTENT_DIR.'/'.$data['file']);

            $post = BlogPost::query()->firstOrNew(['slug' => $data['slug']]);
            $post->fill([
                'title' => $data['title'],
                'excerpt' => $data['excerpt'],
                'content' => $content,
                'thumbnail_url' => '/storage/blog/seed/'.$data['thumbnail'],
                'thumbnail_alt' => $data['thumbnail_alt'],
                'category_id' => $categories[$data['category']]->id,
                'status' => BlogPost::STATUS_PUBLISHED,
                'published_at' => Carbon::parse($data['published_at'], 'Asia/Ho_Chi_Minh')->utc(),
                'reading_minutes' => BlogPost::estimateReadingMinutes($content),
                'seo_title' => $data['seo_title'],
                'seo_description' => $data['seo_description'],
                'seo_keywords' => $data['seo_keywords'],
                'focus_keyword' => $data['focus_keyword'],
            ]);
            $post->author_id ??= $author->id;
            $post->save();

            $post->tags()->sync(collect($data['tags'])->map(
                fn (string $name) => BlogTag::query()->firstOrCreate(['slug' => Slug::make($name)], ['name' => $name])->id
            )->all());
        }
    }

    private function copyImages(): void
    {
        $disk = Storage::disk('public');
        foreach (glob(self::CONTENT_DIR.'/images/*.webp') ?: [] as $file) {
            $target = 'blog/seed/'.basename($file);
            if (! $disk->exists($target)) {
                $disk->put($target, (string) file_get_contents($file));
            }
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function posts(): array
    {
        return [
            [
                'file' => '01-chuyen-the-tieu-thuyet.md',
                'slug' => 'ky-thuat-chuyen-the-tieu-thuyet-thanh-kich-ban-phim-ngan',
                'title' => 'Kỹ thuật chuyển thể tiểu thuyết thành kịch bản phim ngắn',
                'excerpt' => 'Từ tiểu thuyết 100.000 chữ đến kịch bản 15 phút: cách tìm xương sống xung đột, chuyển độc thoại nội tâm thành hành động và cô đọng chi tiết mà không mất "hồn" truyện.',
                'thumbnail' => 'genre-trinh-tham.webp',
                'thumbnail_alt' => 'Nhân vật đứng giữa con hẻm đêm mưa – minh họa chuyển thể truyện trinh thám thành phim ngắn',
                'category' => 'Kỹ thuật biên kịch',
                'tags' => ['Chuyển thể', 'Kịch bản phim ngắn', 'Cấu trúc ba hồi'],
                'published_at' => '2026-10-15 09:00',
                'focus_keyword' => 'chuyển thể tiểu thuyết',
                'seo_title' => 'Chuyển thể tiểu thuyết thành kịch bản phim ngắn: 6 bước',
                'seo_description' => 'Hướng dẫn chuyển thể tiểu thuyết thành kịch bản phim ngắn: tìm xương sống xung đột, biến nội tâm thành hành động, gộp nhân vật và dựng cấu trúc ba hồi.',
                'seo_keywords' => 'chuyển thể tiểu thuyết, kịch bản phim ngắn, viết kịch bản, cấu trúc ba hồi',
            ],
            [
                'file' => '02-phong-cach-hinh-anh-auteur.md',
                'slug' => '18-phong-cach-hinh-anh-auteur',
                'title' => '18 phong cách hình ảnh Auteur cho phim ngắn: nhận diện và cách chọn',
                'excerpt' => 'Cẩm nang 18 phong cách hình ảnh chia thành 6 nhóm – từ low-key noir, anamorphic sử thi đến anime thập niên 90 – giúp bạn định hình "chữ ký" thị giác cho bộ phim.',
                'thumbnail' => 'genre-tien-hiep.webp',
                'thumbnail_alt' => 'Khung cảnh tiên hiệp huyền ảo với sương mờ và ánh sáng ngọc bích',
                'category' => 'Đạo diễn & Visual',
                'tags' => ['Phong cách hình ảnh', 'Đạo diễn', 'Màu sắc điện ảnh'],
                'published_at' => '2026-10-22 09:00',
                'focus_keyword' => 'phong cách hình ảnh',
                'seo_title' => '18 phong cách hình ảnh Auteur: chọn visual cho phim ngắn',
                'seo_description' => 'Tổng hợp 18 phong cách hình ảnh điện ảnh theo 6 nhóm, đặc điểm nhận diện và cách chọn phong cách hình ảnh phù hợp cảm xúc câu chuyện phim ngắn của bạn.',
                'seo_keywords' => 'phong cách hình ảnh, visual điện ảnh, auteur, color grading, phim ngắn',
            ],
            [
                'file' => '03-dinh-dang-kich-ban-final-draft.md',
                'slug' => 'dinh-dang-kich-ban-hollywood-chuan-final-draft',
                'title' => 'Cách định dạng kịch bản Hollywood chuẩn Final Draft',
                'excerpt' => 'Quy chuẩn tiêu đề cảnh, mô tả hành động, căn lề thoại và chuyển cảnh theo chuẩn Final Draft, kèm ví dụ tiếng Việt và checklist nộp hồ sơ dự thi phim ngắn quốc tế.',
                'thumbnail' => 'genre-su-thi.webp',
                'thumbnail_alt' => 'Khung cảnh sử thi rộng lớn minh họa cho trang kịch bản chuẩn Hollywood',
                'category' => 'Tiền kỳ & Xuất bản',
                'tags' => ['Final Draft', 'Định dạng kịch bản', 'Dự thi phim ngắn'],
                'published_at' => '2026-10-29 09:00',
                'focus_keyword' => 'định dạng kịch bản',
                'seo_title' => 'Định dạng kịch bản Hollywood chuẩn Final Draft (có ví dụ)',
                'seo_description' => 'Hướng dẫn định dạng kịch bản chuẩn Hollywood theo Final Draft: thông số trang, 6 thành phần, ví dụ tiếng Việt và các lỗi cần tránh khi gửi kịch bản dự thi.',
                'seo_keywords' => 'định dạng kịch bản, final draft, kịch bản hollywood, slugline, kịch bản dự thi',
            ],
            [
                'file' => '04-xay-dung-nhan-vat-bang-ai.md',
                'slug' => 'xay-dung-nhan-vat-dien-anh-bang-ai',
                'title' => 'Hướng dẫn xây dựng nhân vật điện ảnh bằng AI',
                'excerpt' => 'Quy trình 4 bước dùng AI để xây dựng nhân vật có chiều sâu: mong muốn và nhu cầu, ngoại hình có thể khóa, giọng nói riêng và hành trình thay đổi.',
                'thumbnail' => 'genre-thanh-xuan.webp',
                'thumbnail_alt' => 'Nhóm nhân vật thanh xuân với tạo hình nhất quán do AI hỗ trợ thiết kế',
                'category' => 'AI trong sáng tạo phim',
                'tags' => ['Nhân vật', 'AI', 'Thiết kế nhân vật'],
                'published_at' => '2026-11-05 09:00',
                'focus_keyword' => 'nhân vật điện ảnh',
                'seo_title' => 'Xây dựng nhân vật điện ảnh bằng AI: quy trình 4 bước',
                'seo_description' => 'Cách xây dựng nhân vật điện ảnh bằng AI: xác định mong muốn – nhu cầu, mô tả ngoại hình để khóa ảnh mẫu, tạo giọng nói riêng và thiết kế hành trình thay đổi.',
                'seo_keywords' => 'nhân vật điện ảnh, thiết kế nhân vật AI, xây dựng nhân vật, AI làm phim',
            ],
            [
                'file' => '05-phan-ra-nhip-truyen-phan-canh.md',
                'slug' => 'ky-thuat-phan-ra-nhip-truyen-va-phan-canh',
                'title' => 'Kỹ thuật phân rã nhịp truyện và phân cảnh cho phim ngắn',
                'excerpt' => 'Biến kịch bản thành danh sách cú máy: cách đánh dấu nhịp, đo đường cong kịch tính, chọn cỡ cảnh cho từng nhịp và giữ nhịp phim không lê thê, không hụt hơi.',
                'thumbnail' => 'genre-hanh-dong.webp',
                'thumbnail_alt' => 'Cảnh hành động có chuyển động mạnh minh họa nhịp phim cao trào',
                'category' => 'Tiền kỳ & Xuất bản',
                'tags' => ['Phân cảnh', 'Storyboard', 'Nhịp phim'],
                'published_at' => '2026-11-12 09:00',
                'focus_keyword' => 'phân rã nhịp truyện',
                'seo_title' => 'Phân rã nhịp truyện và phân cảnh: hướng dẫn từ A đến Z',
                'seo_description' => 'Kỹ thuật phân rã nhịp truyện (beat) và phân cảnh (storyboard) cho phim ngắn: đánh dấu nhịp, đường cong kịch tính, chọn cỡ cảnh và tối ưu nhịp phim.',
                'seo_keywords' => 'phân rã nhịp truyện, phân cảnh, storyboard, beat sheet, nhịp phim',
            ],
            [
                'file' => '06-goc-may-anh-sang-theo-the-loai.md',
                'slug' => 'lua-chon-goc-may-va-anh-sang-theo-the-loai-phim',
                'title' => 'Hướng dẫn lựa chọn góc máy và ánh sáng theo thể loại phim',
                'excerpt' => 'Kinh dị, trinh thám, hành động, hài, tình cảm hay sử thi – mỗi thể loại có ngữ pháp góc máy và ánh sáng riêng. Bảng tra nhanh giúp phim ngắn "đúng chất" ngay từ cảnh đầu.',
                'thumbnail' => 'genre-kinh-di.webp',
                'thumbnail_alt' => 'Cảnh kinh dị với ánh sáng low-key và góc máy cao nhìn xuống nhân vật',
                'category' => 'Đạo diễn & Visual',
                'tags' => ['Góc máy', 'Ánh sáng', 'Thể loại phim'],
                'published_at' => '2026-11-18 09:00',
                'focus_keyword' => 'góc máy',
                'seo_title' => 'Chọn góc máy và ánh sáng theo thể loại phim (bảng tra)',
                'seo_description' => 'Cách chọn góc máy, cỡ cảnh và ánh sáng cho 6 thể loại phim: kinh dị, trinh thám, hành động, hài, tình cảm, sử thi – kèm bảng tra nhanh cho phim ngắn.',
                'seo_keywords' => 'góc máy, ánh sáng điện ảnh, cỡ cảnh, quay phim theo thể loại',
            ],
        ];
    }
}

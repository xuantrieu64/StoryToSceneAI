<?php

namespace Tests\Feature\Blog;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Str;

trait BlogTestHelpers
{
    protected function admin(): User
    {
        $user = User::factory()->create();
        $user->role = User::ROLE_ADMIN;
        $user->save();

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    protected function makePost(array $attributes = []): BlogPost
    {
        $title = $attributes['title'] ?? 'Bài viết '.Str::random(6);
        $post = new BlogPost(array_merge([
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)),
            'excerpt' => 'Mô tả ngắn đủ dài cho bài viết thử nghiệm.',
            'content' => "Đoạn mở đầu.\n\n## Mục một\n\nNội dung mục một.\n\n## Mục hai\n\nNội dung mục hai.",
            'status' => BlogPost::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'reading_minutes' => 1,
        ], $attributes));
        $post->save();

        return $post;
    }

    protected function category(string $name = 'Kỹ thuật biên kịch'): BlogCategory
    {
        return BlogCategory::query()->create(['name' => $name, 'slug' => Str::slug($name)]);
    }

    /** @return array<string, mixed> */
    protected function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Kỹ thuật Đạo diễn: góc máy & ánh sáng',
            'excerpt' => 'Hướng dẫn chọn góc máy và ánh sáng phù hợp cho từng thể loại phim ngắn.',
            'content' => str_repeat('Nội dung bài viết về góc máy và ánh sáng. ', 5)."\n\n## Góc máy\n\nChi tiết.",
            'status' => 'draft',
            'tags' => ['Góc máy', 'Ánh sáng'],
        ], $overrides);
    }
}

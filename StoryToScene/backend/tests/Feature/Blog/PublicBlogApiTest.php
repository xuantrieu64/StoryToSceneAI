<?php

namespace Tests\Feature\Blog;

use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBlogApiTest extends TestCase
{
    use BlogTestHelpers, RefreshDatabase;

    public function test_list_only_contains_published_posts(): void
    {
        $live = $this->makePost(['title' => 'Bài đã xuất bản']);
        $this->makePost(['title' => 'Bản nháp', 'status' => BlogPost::STATUS_DRAFT, 'published_at' => null]);
        $this->makePost(['title' => 'Hẹn giờ', 'published_at' => now()->addDay()]);

        $response = $this->getJson('/api/blog/posts')->assertOk();

        $this->assertSame([$live->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('meta.total', 1)
            ->assertJsonPath('seo.json_ld.0.@type', 'Blog');
    }

    public function test_list_filters_by_category_and_returns_404_for_unknown_category(): void
    {
        $category = $this->category();
        $inCategory = $this->makePost(['category_id' => $category->id]);
        $this->makePost();

        $this->getJson('/api/blog/posts?category='.$category->slug)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inCategory->id)
            ->assertJsonPath('category.slug', $category->slug);

        $this->getJson('/api/blog/posts?category=khong-ton-tai')->assertNotFound();
    }

    public function test_show_renders_safe_html_with_toc_and_seo(): void
    {
        $post = $this->makePost([
            'title' => 'Bài viết an toàn',
            'focus_keyword' => 'an toàn',
            'content' => "# Tiêu đề H1 trong nội dung\n\n<script>alert(1)</script>\n\n[bấm](javascript:alert(1))\n\n## Phần một\n\n![Ảnh minh họa](/storage/blog/a.webp \"Chú thích\")\n\n### Phần nhỏ\n\n| A | B |\n| --- | --- |\n| 1 | 2 |",
        ]);

        $response = $this->getJson('/api/blog/posts/'.$post->slug)->assertOk();
        $html = $response->json('data.content_html');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<h1', $html, 'H1 trong nội dung phải bị hạ cấp');
        $this->assertStringContainsString('<h2 id="tieu-de-h1-trong-noi-dung">', $html);
        $this->assertStringContainsString('<figure><img src="/storage/blog/a.webp" alt="Ảnh minh họa" loading="lazy" decoding="async"><figcaption>Chú thích</figcaption></figure>', $html);
        $this->assertStringContainsString('<div class="table-scroll"', $html);

        $this->assertSame(['tieu-de-h1-trong-noi-dung', 'phan-mot', 'phan-nho'], array_column($response->json('data.toc'), 'id'));
        $response->assertJsonPath('data.seo.json_ld.0.@type', 'BlogPosting')
            ->assertJsonPath('data.seo.json_ld.1.@type', 'BreadcrumbList')
            ->assertJsonPath('data.seo.og.type', 'article')
            ->assertJsonPath('data.seo.canonical', config('blog.site_url').'/blog/'.$post->slug);
    }

    public function test_show_inserts_internal_link_to_related_post_by_focus_keyword(): void
    {
        $target = $this->makePost(['title' => 'Góc máy theo thể loại', 'focus_keyword' => 'góc máy']);
        $post = $this->makePost(['content' => "Chọn góc máy đúng giúp phim thuyết phục hơn.\n\n## Mục\n\nNội dung."]);

        $html = $this->getJson('/api/blog/posts/'.$post->slug)->json('data.content_html');

        $this->assertStringContainsString('<a href="/blog/'.$target->slug.'"', $html);
        $this->assertStringContainsString('data-internal-link="auto">góc máy</a>', $html);
    }

    public function test_draft_and_unknown_posts_are_not_found(): void
    {
        $draft = $this->makePost(['status' => BlogPost::STATUS_DRAFT, 'published_at' => null]);

        $this->getJson('/api/blog/posts/'.$draft->slug)->assertNotFound();
        $this->getJson('/api/blog/posts/khong-co-bai-nay')->assertNotFound();
    }

    public function test_related_posts_prefer_same_category(): void
    {
        $category = $this->category();
        $post = $this->makePost(['category_id' => $category->id]);
        $sameCategory = $this->makePost(['category_id' => $category->id, 'published_at' => now()->subWeek()]);
        $this->makePost();

        $related = $this->getJson('/api/blog/posts/'.$post->slug)->json('data.related');

        $this->assertSame($sameCategory->id, $related[0]['id']);
        $this->assertNotContains($post->id, array_column($related, 'id'));
    }
}

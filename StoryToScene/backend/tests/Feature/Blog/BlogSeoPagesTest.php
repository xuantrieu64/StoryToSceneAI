<?php

namespace Tests\Feature\Blog;

use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogSeoPagesTest extends TestCase
{
    use BlogTestHelpers, RefreshDatabase;

    private string $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->template = tempnam(sys_get_temp_dir(), 'spa');
        file_put_contents($this->template, '<!doctype html><html lang="vi"><head><meta charset="UTF-8" /><meta name="description" content="Mặc định" /><title>StoryToScene</title></head><body><div id="root"></div><script type="module" src="/assets/app.js"></script></body></html>');
        config(['blog.spa_index' => $this->template, 'blog.spa_index_cache' => 0, 'blog.site_url' => 'https://storytoscene.test']);
    }

    protected function tearDown(): void
    {
        @unlink($this->template);
        parent::tearDown();
    }

    public function test_post_page_contains_server_rendered_seo_tags_and_content(): void
    {
        $post = $this->makePost([
            'title' => 'Định dạng kịch bản "chuẩn" & đẹp',
            'seo_title' => 'Định dạng kịch bản chuẩn Final Draft',
            'seo_description' => 'Mô tả SEO <b>an toàn</b>',
            'thumbnail_url' => '/storage/blog/x.webp',
            'thumbnail_alt' => 'Ảnh bìa',
        ]);

        $html = $this->get('/blog/'.$post->slug)->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->getContent();

        $this->assertSame(1, substr_count($html, '<title'), 'Chỉ có một thẻ <title>');
        $this->assertSame(1, substr_count($html, 'name="description"'), 'Chỉ có một meta description');
        $this->assertStringContainsString('<title data-seo="server">Định dạng kịch bản chuẩn Final Draft | StoryToScene</title>', $html);
        $this->assertStringContainsString('content="Mô tả SEO &lt;b&gt;an toàn&lt;/b&gt;"', $html);
        $this->assertStringContainsString('<link data-seo="server" rel="canonical" href="https://storytoscene.test/blog/'.$post->slug.'">', $html);
        $this->assertStringContainsString('property="og:image" content="https://storytoscene.test/storage/blog/x.webp"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);
        $this->assertStringContainsString('<h1>Định dạng kịch bản &quot;chuẩn&quot; &amp; đẹp</h1>', $html);
        $this->assertStringContainsString('<script type="module" src="/assets/app.js"></script>', $html, 'Vẫn tải ứng dụng React');

        preg_match_all('#<script data-seo="server" type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $schemas = array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
        $this->assertSame(['BlogPosting', 'BreadcrumbList'], array_column($schemas, '@type'));
        $this->assertSame('https://storytoscene.test/blog/'.$post->slug, $schemas[0]['mainEntityOfPage']['@id']);
    }

    public function test_unpublished_post_page_returns_404_with_noindex(): void
    {
        $draft = $this->makePost(['status' => BlogPost::STATUS_DRAFT, 'published_at' => null]);

        $response = $this->get('/blog/'.$draft->slug)->assertNotFound();
        $this->assertStringContainsString('noindex', $response->getContent());
    }

    public function test_category_slug_under_blog_redirects_to_category_listing(): void
    {
        $category = $this->category('Đạo diễn & Visual');

        $this->get('/blog/'.$category->slug)->assertMovedPermanently()->assertRedirect('/blog?danh-muc='.$category->slug);
        $this->get('/blog?danh-muc='.$category->slug)->assertOk();
        $this->get('/blog?danh-muc=khong-ton-tai')->assertNotFound();
    }

    public function test_index_page_lists_posts_and_has_no_cookies(): void
    {
        $post = $this->makePost(['title' => 'Bài trong danh sách']);

        $response = $this->get('/blog')->assertOk();

        $this->assertStringContainsString('href="/blog/'.$post->slug.'"', $response->getContent());
        $this->assertStringContainsString('<link data-seo="server" rel="canonical" href="https://storytoscene.test/blog">', $response->getContent());
        $this->assertEmpty($response->headers->getCookies(), 'Trang công khai không gửi cookie');
    }

    public function test_sitemap_lists_only_published_posts(): void
    {
        $live = $this->makePost(['thumbnail_url' => '/storage/blog/a.webp']);
        $draft = $this->makePost(['status' => BlogPost::STATUS_DRAFT, 'published_at' => null]);
        $external = $this->makePost(['canonical_url' => 'https://medium.com/bai-goc']);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        $this->assertNotFalse(simplexml_load_string($xml), 'Sitemap phải là XML hợp lệ');
        $this->assertStringContainsString('<loc>https://storytoscene.test/blog/'.$live->slug.'</loc>', $xml);
        $this->assertStringContainsString('<image:loc>https://storytoscene.test/storage/blog/a.webp</image:loc>', $xml);
        $this->assertStringNotContainsString($draft->slug, $xml);
        $this->assertStringNotContainsString($external->slug, $xml, 'Bài có canonical ngoài site không nằm trong sitemap');
    }

    public function test_robots_txt_points_to_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: https://storytoscene.test/sitemap.xml')
            ->assertSee('Disallow: /admin');
    }
}

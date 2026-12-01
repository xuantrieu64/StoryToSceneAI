<?php

namespace App\Services\Blog;

use App\Models\BlogCategory;
use App\Models\BlogPost;

/**
 * Dữ liệu SEO (meta, Open Graph, Twitter Card, JSON-LD) cho trang Blog.
 * Cùng một nguồn được dùng cho: API (SPA tự cập nhật <head> khi điều hướng)
 * và trang render phía server (crawler / mạng xã hội nhận đúng thẻ ngay trong HTML).
 */
class BlogSeo
{
    public function __construct(private readonly BlogService $blog) {}

    /**
     * @return array<string, mixed>
     */
    public function forPost(BlogPost $post): array
    {
        $siteName = (string) config('blog.site_name');
        $canonical = $this->blog->canonicalUrl($post);
        $title = $post->seo_title ?: $post->title;
        $description = $post->seo_description ?: $post->excerpt;
        $image = $this->blog->absoluteImage($post->og_image_url ?: $post->thumbnail_url)
            ?? $this->blog->siteUrl((string) config('blog.default_og_image'));
        $imageAlt = $post->thumbnail_alt ?: $post->title;
        $keywords = $this->keywords($post);
        $published = $post->published_at?->toAtomString();
        $modified = $post->updated_at?->toAtomString();
        $indexable = $post->isPublished();

        $breadcrumbs = [
            ['name' => 'Trang chủ', 'url' => $this->blog->siteUrl('/')],
            ['name' => 'Blog', 'url' => $this->blog->siteUrl('/blog')],
        ];
        if ($post->category) {
            $breadcrumbs[] = ['name' => $post->category->name, 'url' => $this->blog->siteUrl('/blog?danh-muc='.$post->category->slug)];
        }
        $breadcrumbs[] = ['name' => $post->title, 'url' => $canonical];

        $article = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'headline' => mb_substr($post->title, 0, 110),
            'description' => $description,
            'image' => [$image],
            'datePublished' => $published,
            'dateModified' => $modified ?? $published,
            'author' => [
                '@type' => 'Person',
                'name' => $post->author?->name ?? $siteName,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => $siteName,
                'logo' => ['@type' => 'ImageObject', 'url' => $this->blog->siteUrl((string) config('blog.publisher_logo'))],
            ],
            'articleSection' => $post->category?->name,
            'keywords' => $keywords !== '' ? $keywords : null,
            'inLanguage' => 'vi-VN',
            'url' => $canonical,
        ], fn ($v) => $v !== null);

        return [
            'title' => $this->fullTitle($title),
            'description' => $description,
            'keywords' => $keywords,
            'canonical' => $canonical,
            'robots' => $indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow',
            'og' => [
                'type' => 'article',
                'site_name' => $siteName,
                'locale' => config('blog.locale'),
                'title' => $title,
                'description' => $description,
                'url' => $canonical,
                'image' => $image,
                'image_alt' => $imageAlt,
                'published_time' => $published,
                'modified_time' => $modified,
                'section' => $post->category?->name,
                'tags' => $post->tags->pluck('name')->all(),
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'site' => config('blog.twitter_site'),
                'title' => $title,
                'description' => $description,
                'image' => $image,
                'image_alt' => $imageAlt,
            ],
            'json_ld' => [$article, $this->breadcrumbList($breadcrumbs)],
            'breadcrumbs' => $breadcrumbs,
        ];
    }

    /**
     * @param  iterable<BlogPost>  $posts
     * @return array<string, mixed>
     */
    public function forIndex(iterable $posts, ?BlogCategory $category = null, int $page = 1): array
    {
        $siteName = (string) config('blog.site_name');
        $baseTitle = $category ? $category->name.' – Blog' : (string) config('blog.index_title');
        $description = $category?->description ?: (string) config('blog.index_description');

        $query = array_filter(['danh-muc' => $category?->slug, 'trang' => $page > 1 ? $page : null]);
        $canonical = $this->blog->siteUrl('/blog'.($query ? '?'.http_build_query($query) : ''));
        $image = $this->blog->siteUrl((string) config('blog.default_og_image'));

        $breadcrumbs = [
            ['name' => 'Trang chủ', 'url' => $this->blog->siteUrl('/')],
            ['name' => 'Blog', 'url' => $this->blog->siteUrl('/blog')],
        ];
        if ($category) {
            $breadcrumbs[] = ['name' => $category->name, 'url' => $canonical];
        }

        $items = [];
        $position = 1;
        foreach ($posts as $post) {
            $items[] = ['@type' => 'ListItem', 'position' => $position++, 'url' => $this->blog->siteUrl($this->blog->postPath($post)), 'name' => $post->title];
        }

        $title = $page > 1 ? "{$baseTitle} – Trang {$page}" : $baseTitle;

        return [
            'title' => $this->fullTitle($title),
            'description' => $description,
            'keywords' => 'viết kịch bản, chuyển thể tiểu thuyết, phân cảnh, kịch bản phim ngắn, AI điện ảnh',
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large',
            'og' => [
                'type' => 'website',
                'site_name' => $siteName,
                'locale' => config('blog.locale'),
                'title' => $title,
                'description' => $description,
                'url' => $canonical,
                'image' => $image,
                'image_alt' => $siteName,
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'site' => config('blog.twitter_site'),
                'title' => $title,
                'description' => $description,
                'image' => $image,
                'image_alt' => $siteName,
            ],
            'json_ld' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Blog',
                    'name' => $baseTitle,
                    'description' => $description,
                    'url' => $canonical,
                    'inLanguage' => 'vi-VN',
                    'publisher' => ['@type' => 'Organization', 'name' => $siteName],
                    'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
                ],
                $this->breadcrumbList($breadcrumbs),
            ],
            'breadcrumbs' => $breadcrumbs,
        ];
    }

    /** "Tiêu đề | StoryToScene" – không lặp tên site nếu tiêu đề đã có. */
    public function fullTitle(string $title): string
    {
        $siteName = (string) config('blog.site_name');

        return str_contains(mb_strtolower($title), mb_strtolower($siteName)) ? $title : "{$title} | {$siteName}";
    }

    private function keywords(BlogPost $post): string
    {
        $parts = collect(explode(',', (string) $post->seo_keywords))
            ->prepend((string) $post->focus_keyword)
            ->map(fn ($k) => trim($k))
            ->filter()
            ->unique(fn ($k) => mb_strtolower($k));

        return $parts->implode(', ');
    }

    /**
     * @param  array<int, array{name: string, url: string}>  $crumbs
     * @return array<string, mixed>
     */
    private function breadcrumbList(array $crumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($c, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $c['name'],
                'item' => $c['url'],
            ], $crumbs, array_keys($crumbs)),
        ];
    }

    /**
     * Thẻ <head> (đã escape) – gắn data-seo="server" để SPA thay thế khi điều hướng.
     *
     * @param  array<string, mixed>  $seo
     */
    public function toHeadHtml(array $seo): string
    {
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $tags = [];
        $tags[] = '<title data-seo="server">'.$e($seo['title']).'</title>';

        $meta = fn (string $attr, string $key, ?string $value) => $value === null || $value === ''
            ? null
            : '<meta data-seo="server" '.$attr.'="'.$e($key).'" content="'.$e($value).'">';

        $tags[] = $meta('name', 'description', $seo['description']);
        $tags[] = $meta('name', 'keywords', $seo['keywords'] ?? null);
        $tags[] = $meta('name', 'robots', $seo['robots']);
        $tags[] = '<link data-seo="server" rel="canonical" href="'.$e($seo['canonical']).'">';

        foreach ($seo['og'] as $key => $value) {
            if ($key === 'tags') {
                foreach ((array) $value as $tag) {
                    $tags[] = $meta('property', 'article:tag', $tag);
                }

                continue;
            }
            $property = match ($key) {
                'published_time', 'modified_time', 'section' => 'article:'.$key,
                'image_alt' => 'og:image:alt',
                default => 'og:'.$key,
            };
            $tags[] = $meta('property', $property, is_string($value) ? $value : null);
        }
        foreach ($seo['twitter'] as $key => $value) {
            $tags[] = $meta('name', 'twitter:'.($key === 'image_alt' ? 'image:alt' : $key), is_string($value) ? $value : null);
        }

        foreach ($seo['json_ld'] as $schema) {
            // JSON_HEX_TAG: "</script>" trong dữ liệu không thể đóng thẻ sớm.
            $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
            $tags[] = '<script data-seo="server" type="application/ld+json">'.$json.'</script>';
        }

        return implode("\n    ", array_filter($tags));
    }
}

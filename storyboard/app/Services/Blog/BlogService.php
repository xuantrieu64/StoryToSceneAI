<?php

namespace App\Services\Blog;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class BlogService
{
    public function siteUrl(string $path = ''): string
    {
        $base = (string) config('blog.site_url');
        if ($path === '') {
            return $base;
        }

        return preg_match('#^https?://#i', $path) ? $path : $base.'/'.ltrim($path, '/');
    }

    /** Đường dẫn nội bộ (tương đối) của bài viết – dùng cho link trong SPA. */
    public function postPath(BlogPost $post): string
    {
        return '/blog/'.$post->slug;
    }

    /** URL chuẩn (canonical) của bài: URL tùy chỉnh nếu có, ngược lại /blog/{slug}. */
    public function canonicalUrl(BlogPost $post): string
    {
        return $post->canonical_url ?: $this->siteUrl($this->postPath($post));
    }

    /** URL tuyệt đối của ảnh (ảnh upload lưu dạng /storage/...). */
    public function absoluteImage(?string $url): ?string
    {
        return $url ? $this->siteUrl($url) : null;
    }

    public function publishedQuery(): Builder
    {
        return BlogPost::query()
            ->published()
            ->with(['category:id,name,slug', 'author:id,full_name', 'tags:id,name,slug']);
    }

    public function findPublishedBySlug(string $slug): ?BlogPost
    {
        return $this->publishedQuery()->where('slug', $slug)->first();
    }

    /**
     * Bài liên quan: cùng danh mục hoặc chung tag (nhiều tag chung xếp trước), bổ sung bài mới nhất nếu thiếu.
     *
     * @return Collection<int, BlogPost>
     */
    public function related(BlogPost $post, int $limit = 3): Collection
    {
        $tagIds = $post->tags->pluck('id')->all();

        $candidates = $this->publishedQuery()
            ->whereKeyNot($post->id)
            ->where(function (Builder $q) use ($post, $tagIds) {
                $q->when($post->category_id, fn (Builder $q) => $q->orWhere('category_id', $post->category_id))
                    ->when($tagIds, fn (Builder $q) => $q->orWhereHas('tags', fn (Builder $t) => $t->whereIn('blog_tags.id', $tagIds)));
            })
            ->latest('published_at')
            ->limit(20)
            ->get();

        $ranked = $candidates
            ->sortByDesc(fn (BlogPost $p) => ($p->category_id === $post->category_id ? 1 : 0)
                + $p->tags->pluck('id')->intersect($tagIds)->count() * 2
                + $p->published_at->timestamp / 1e12)
            ->take($limit)
            ->values();

        if ($ranked->count() < $limit) {
            $more = $this->publishedQuery()
                ->whereKeyNot($post->id)
                ->whereNotIn('id', $ranked->pluck('id'))
                ->latest('published_at')
                ->limit($limit - $ranked->count())
                ->get();
            $ranked = $ranked->concat($more);
        }

        return new Collection($ranked->all());
    }

    /**
     * Đích internal link tự động: các bài đã xuất bản khác có focus keyword, ưu tiên bài liên quan.
     *
     * @param  Collection<int, BlogPost>|null  $related
     * @return array<int, array{keyword: string, url: string, title: string}>
     */
    public function internalLinkTargets(BlogPost $post, ?Collection $related = null): array
    {
        $relatedIds = $related?->pluck('id')->all() ?? [];

        return BlogPost::query()
            ->published()
            ->whereKeyNot($post->id)
            ->whereNotNull('focus_keyword')
            ->where('focus_keyword', '!=', '')
            ->get(['id', 'title', 'slug', 'focus_keyword', 'published_at'])
            ->sortByDesc(fn (BlogPost $p) => in_array($p->id, $relatedIds, true) ? 1 : 0)
            ->map(fn (BlogPost $p) => [
                'keyword' => (string) $p->focus_keyword,
                'url' => $this->postPath($p),
                'title' => $p->title,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{html: string, toc: array<int, array{id: string, text: string, level: int}>, images: array<int, array{src: string, alt: string}>}
     */
    public function render(BlogPost $post, ?Collection $related = null): array
    {
        $host = parse_url((string) config('blog.site_url'), PHP_URL_HOST) ?: null;

        return (new BlogContentRenderer($host))->render($post->content, $this->internalLinkTargets($post, $related));
    }
}

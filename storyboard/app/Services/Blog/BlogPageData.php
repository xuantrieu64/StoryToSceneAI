<?php

namespace App\Services\Blog;

use App\Http\Resources\Blog\BlogPostCardResource;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Dữ liệu đầy đủ của trang Blog (danh sách / chi tiết).
 * Dùng chung cho API JSON và trang HTML render phía server → SEO và giao diện luôn khớp nhau.
 */
class BlogPageData
{
    public function __construct(
        private readonly BlogService $blog,
        private readonly BlogSeo $seo,
    ) {}

    /**
     * @param  array{category?: ?string, tag?: ?string, q?: ?string, page?: int, per_page?: int}  $filters
     * @return array{posts: LengthAwarePaginator, category: ?BlogCategory, tag: ?BlogTag, seo: array<string, mixed>}|null null = danh mục/tag không tồn tại
     */
    public function index(array $filters): ?array
    {
        $category = null;
        $tag = null;

        if (! empty($filters['category'])) {
            $category = BlogCategory::query()->where('slug', $filters['category'])->first();
            if (! $category) {
                return null;
            }
        }
        if (! empty($filters['tag'])) {
            $tag = BlogTag::query()->where('slug', $filters['tag'])->first();
            if (! $tag) {
                return null;
            }
        }

        $q = trim((string) ($filters['q'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $posts = $this->blog->publishedQuery()
            ->when($category, fn (Builder $b) => $b->where('category_id', $category->id))
            ->when($tag, fn (Builder $b) => $b->whereHas('tags', fn (Builder $t) => $t->whereKey($tag->id)))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('excerpt', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->latest('published_at')
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? config('blog.per_page')), ['*'], 'page', $page);

        return [
            'posts' => $posts,
            'category' => $category,
            'tag' => $tag,
            'seo' => $this->seo->forIndex($posts->items(), $category, $page),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function post(BlogPost $post, Request $request): array
    {
        $post->loadMissing(['category:id,name,slug', 'author:id,full_name', 'tags:id,name,slug']);
        $related = $this->blog->related($post);
        $rendered = $this->blog->render($post, $related);

        return [
            ...(new BlogPostCardResource($post))->toArray($request),
            'content_html' => $rendered['html'],
            'toc' => $rendered['toc'],
            'tags' => $post->tags->map(fn (BlogTag $t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug])->values()->all(),
            'canonical_url' => $this->blog->canonicalUrl($post),
            'related' => BlogPostCardResource::collection($related)->toArray($request),
            'seo' => $this->seo->forPost($post),
        ];
    }

    /** @return array<int, array{id: int, name: string, slug: string, description: ?string, posts_count: int}> */
    public function categories(): array
    {
        return BlogCategory::query()
            ->withCount(['posts' => fn (Builder $q) => $q->published()])
            ->orderBy('name')
            ->get()
            ->map(fn (BlogCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'posts_count' => (int) $c->posts_count,
            ])
            ->all();
    }
}

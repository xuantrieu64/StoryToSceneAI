<?php

namespace App\Http\Controllers\Api\Blog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Blog\BlogPostCardResource;
use App\Models\BlogTag;
use App\Services\Blog\BlogPageData;
use App\Services\Blog\BlogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API công khai: chỉ trả bài đã xuất bản. */
class PublicBlogController extends Controller
{
    public function __construct(
        private readonly BlogPageData $pages,
        private readonly BlogService $blog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:140'],
            'tag' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $result = $this->pages->index($data);
        abort_if($result === null, 404, __('Không tìm thấy danh mục hoặc thẻ.'));

        $posts = $result['posts'];

        return response()->json([
            'data' => BlogPostCardResource::collection($posts->items())->toArray($request),
            'meta' => [
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'per_page' => $posts->perPage(),
                'total' => $posts->total(),
            ],
            'category' => $result['category']?->only(['id', 'name', 'slug', 'description']),
            'tag' => $result['tag']?->only(['id', 'name', 'slug']),
            'seo' => $result['seo'],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $post = $this->blog->findPublishedBySlug($slug);
        abort_unless($post, 404, __('Không tìm thấy bài viết.'));

        return response()->json(['data' => $this->pages->post($post, $request)]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->pages->categories()]);
    }

    public function tags(): JsonResponse
    {
        $tags = BlogTag::query()
            ->whereHas('posts', fn (Builder $q) => $q->published())
            ->withCount(['posts' => fn (Builder $q) => $q->published()])
            ->orderByDesc('posts_count')
            ->orderBy('name')
            ->get()
            ->map(fn (BlogTag $t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'posts_count' => (int) $t->posts_count]);

        return response()->json(['data' => $tags]);
    }
}

<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\BlogPostRequest;
use App\Http\Resources\Blog\AdminBlogPostResource;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Services\Blog\BlogContentRenderer;
use App\Services\Blog\BlogService;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Quản trị bài viết (yêu cầu auth:sanctum + admin). */
class BlogPostController extends Controller
{
    public function __construct(private readonly BlogService $blog) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:draft,published'],
            'category_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $q = trim((string) ($data['q'] ?? ''));

        $posts = BlogPost::query()
            ->with(['category:id,name,slug', 'author:id,full_name', 'tags:id,name,slug'])
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('slug', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($data['status'] ?? null, fn (Builder $b, $s) => $b->where('status', $s))
            ->when($data['category_id'] ?? null, fn (Builder $b, $c) => $b->where('category_id', $c))
            ->latest('updated_at')
            ->paginate(20);

        return AdminBlogPostResource::collection($posts);
    }

    public function show(BlogPost $post): AdminBlogPostResource
    {
        return new AdminBlogPostResource($post->load(['category', 'author', 'tags']));
    }

    public function store(BlogPostRequest $request): JsonResponse
    {
        $post = new BlogPost;
        $post->author_id = $request->user()->id;
        $this->fillAndSave($post, $request);

        return (new AdminBlogPostResource($post->load(['category', 'author', 'tags'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(BlogPostRequest $request, BlogPost $post): AdminBlogPostResource
    {
        $this->fillAndSave($post, $request);

        return new AdminBlogPostResource($post->load(['category', 'author', 'tags']));
    }

    public function destroy(BlogPost $post): JsonResponse
    {
        $post->delete();

        return response()->json(['message' => __('Đã xóa bài viết.')]);
    }

    /** Xem trước nội dung (Markdown → HTML giống trang công khai), không lưu. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:200000'],
            'post_id' => ['nullable', 'integer'],
        ]);

        $content = (string) ($data['content'] ?? '');
        $host = parse_url((string) config('blog.site_url'), PHP_URL_HOST) ?: null;
        $post = isset($data['post_id']) ? BlogPost::query()->find($data['post_id']) : null;
        $targets = $post ? $this->blog->internalLinkTargets($post) : $this->allLinkTargets();

        $rendered = (new BlogContentRenderer($host))->render($content, $targets);

        return response()->json(['data' => [
            ...$rendered,
            'reading_minutes' => BlogPost::estimateReadingMinutes($content),
        ]]);
    }

    private function fillAndSave(BlogPost $post, BlogPostRequest $request): void
    {
        $data = $request->validated();

        DB::transaction(function () use ($post, $data) {
            $post->fill(collect($data)->except(['tags', 'slug', 'published_at'])->all());

            $post->slug = $data['slug'] ?? ($post->exists && $post->slug ? $post->slug : BlogPost::uniqueSlug($data['title'], $post->id));
            $post->reading_minutes = BlogPost::estimateReadingMinutes($data['content']);

            if ($data['status'] === BlogPost::STATUS_PUBLISHED) {
                // Xuất bản: dùng ngày đăng được chọn, hoặc giữ ngày cũ, hoặc "bây giờ".
                $post->published_at = $data['published_at'] ?? $post->published_at ?? now();
            } else {
                $post->published_at = $data['published_at'] ?? null;
            }

            $post->save();

            if (array_key_exists('tags', $data)) {
                $post->tags()->sync($this->tagIds($data['tags'] ?? []));
            }
        });
    }

    /**
     * Tên thẻ → id (tạo thẻ mới nếu chưa có, so khớp theo slug).
     *
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function tagIds(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
            $slug = Slug::make($name, 90);
            if ($name === '' || $slug === '') {
                continue;
            }
            $ids[] = BlogTag::query()->firstOrCreate(['slug' => $slug], ['name' => $name])->id;
        }

        return array_values(array_unique($ids));
    }

    /** @return array<int, array{keyword: string, url: string, title: string}> */
    private function allLinkTargets(): array
    {
        return BlogPost::query()->published()
            ->whereNotNull('focus_keyword')->where('focus_keyword', '!=', '')
            ->get(['title', 'slug', 'focus_keyword'])
            ->map(fn (BlogPost $p) => ['keyword' => (string) $p->focus_keyword, 'url' => '/blog/'.$p->slug, 'title' => $p->title])
            ->all();
    }
}

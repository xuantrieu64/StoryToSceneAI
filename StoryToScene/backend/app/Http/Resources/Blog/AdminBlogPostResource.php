<?php

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bài viết cho trang quản trị: đủ trường gốc (Markdown, SEO) để chỉnh sửa.
 *
 * @mixin BlogPost
 */
class AdminBlogPostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'content' => $this->when(! $request->routeIs('admin.blog.posts.index'), $this->content),
            'thumbnail_url' => $this->thumbnail_url,
            'thumbnail_alt' => $this->thumbnail_alt,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug] : null),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug])->values()),
            'author' => $this->whenLoaded('author', fn () => $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null),
            'status' => $this->status,
            'is_live' => $this->isPublished(),
            'published_at' => $this->published_at?->toAtomString(),
            'created_at' => $this->created_at?->toAtomString(),
            'updated_at' => $this->updated_at?->toAtomString(),
            'reading_minutes' => $this->reading_minutes,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'seo_keywords' => $this->seo_keywords,
            'focus_keyword' => $this->focus_keyword,
            'og_image_url' => $this->og_image_url,
            'canonical_url' => $this->canonical_url,
        ];
    }
}

<?php

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bài viết dạng thẻ (danh sách, bài liên quan, khối Blog trang chủ).
 *
 * @mixin BlogPost
 */
class BlogPostCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'url' => '/blog/'.$this->slug,
            'excerpt' => $this->excerpt,
            'thumbnail_url' => $this->thumbnail_url,
            'thumbnail_alt' => $this->thumbnail_alt ?: $this->title,
            'reading_minutes' => $this->reading_minutes,
            'published_at' => $this->published_at?->toAtomString(),
            'updated_at' => $this->updated_at?->toAtomString(),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null),
            'author' => $this->whenLoaded('author', fn () => $this->author ? ['name' => $this->author->name] : null),
        ];
    }
}

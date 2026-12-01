<?php

namespace App\Models;

use App\Support\Slug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'title', 'slug', 'excerpt', 'content', 'thumbnail_url', 'thumbnail_alt',
    'category_id', 'status', 'published_at', 'reading_minutes',
    'seo_title', 'seo_description', 'seo_keywords', 'focus_keyword', 'og_image_url', 'canonical_url',
])]
class BlogPost extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'reading_minutes' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, 'blog_post_tag')->orderBy('name');
    }

    /** Bài đã xuất bản và đã tới giờ đăng (bài hẹn giờ trong tương lai chưa hiện). */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    /** Ước lượng thời gian đọc (~220 từ/phút) từ nội dung Markdown. */
    public static function estimateReadingMinutes(string $markdown): int
    {
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)|[#>*_`\[\]()-]/u', ' ', $markdown) ?? '';
        $words = count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return max(1, (int) ceil($words / 220));
    }

    /** Slug duy nhất trong bảng (thêm hậu tố -2, -3… khi trùng). */
    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        return Slug::unique($source, fn (string $slug) => static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists(), 'bai-viet');
    }
}

<?php

namespace App\Http\Requests\Blog;

use App\Models\BlogPost;
use App\Support\Slug;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlogPostRequest extends FormRequest
{
    /** Quyền đã được kiểm tra bởi middleware auth:sanctum + admin trên route. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($v) => is_string($v) ? trim($v) : $v;
        $nullIfEmpty = fn ($v) => is_string($v) && trim($v) === '' ? null : $trim($v);

        $slug = $nullIfEmpty($this->input('slug'));

        $this->merge([
            'title' => $trim($this->input('title')),
            'slug' => $slug !== null ? Slug::make((string) $slug, 200) : null,
            'excerpt' => $trim($this->input('excerpt')),
            'thumbnail_url' => $nullIfEmpty($this->input('thumbnail_url')),
            'thumbnail_alt' => $nullIfEmpty($this->input('thumbnail_alt')),
            'seo_title' => $nullIfEmpty($this->input('seo_title')),
            'seo_description' => $nullIfEmpty($this->input('seo_description')),
            'seo_keywords' => $nullIfEmpty($this->input('seo_keywords')),
            'focus_keyword' => $nullIfEmpty($this->input('focus_keyword')),
            'og_image_url' => $nullIfEmpty($this->input('og_image_url')),
            'canonical_url' => $nullIfEmpty($this->input('canonical_url')),
        ]);
    }

    public function rules(): array
    {
        $postId = $this->route('post')?->id;

        return [
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_posts', 'slug')->ignore($postId)],
            'excerpt' => ['required', 'string', 'min:20', 'max:500'],
            'content' => ['required', 'string', 'min:50', 'max:200000'],
            'thumbnail_url' => ['nullable', 'string', 'max:2048', $this->imageUrlRule()],
            'thumbnail_alt' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('blog_categories', 'id')],
            'tags' => ['nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'min:1', 'max:60', 'distinct:ignore_case'],
            'status' => ['required', Rule::in(BlogPost::STATUSES)],
            'published_at' => ['nullable', 'date'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'og_image_url' => ['nullable', 'string', 'max:2048', $this->imageUrlRule()],
            'canonical_url' => ['nullable', 'url:https,http', 'max:2048'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('tiêu đề'),
            'slug' => 'slug',
            'excerpt' => __('mô tả ngắn'),
            'content' => __('nội dung'),
            'thumbnail_url' => __('ảnh đại diện'),
            'thumbnail_alt' => __('ALT ảnh đại diện'),
            'category_id' => __('danh mục'),
            'tags' => __('thẻ'),
            'tags.*' => __('thẻ'),
            'status' => __('trạng thái'),
            'published_at' => __('ngày đăng'),
            'seo_title' => 'SEO title',
            'seo_description' => 'meta description',
            'seo_keywords' => __('từ khóa SEO'),
            'focus_keyword' => 'focus keyword',
            'og_image_url' => __('ảnh OG'),
            'canonical_url' => 'canonical URL',
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => __('Slug chỉ gồm chữ thường không dấu, số và dấu gạch ngang.'),
            'slug.unique' => __('Slug này đã được dùng cho bài viết khác.'),
        ];
    }

    /** Chỉ nhận ảnh đã upload lên hệ thống (/storage/...) hoặc URL https. */
    private function imageUrlRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value)) {
                return;
            }
            $isUpload = (bool) preg_match('#^/storage/[A-Za-z0-9/_\-.]+$#', $value) && ! str_contains($value, '..');
            $isHttps = filter_var($value, FILTER_VALIDATE_URL) && str_starts_with(strtolower($value), 'https://');
            if (! $isUpload && ! $isHttps) {
                $fail(__('Đường dẫn ảnh không hợp lệ (dùng ảnh đã tải lên hoặc URL https).'));
            }
        };
    }
}

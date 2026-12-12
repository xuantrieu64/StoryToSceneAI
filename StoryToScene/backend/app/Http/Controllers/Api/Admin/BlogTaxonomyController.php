<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogTag;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Quản trị Danh mục và Thẻ của Blog. */
class BlogTaxonomyController extends Controller
{
    /* ------------------------------ Danh mục ------------------------------ */

    public function categories(): JsonResponse
    {
        $items = BlogCategory::query()->withCount('posts')->orderBy('name')->get()
            ->map(fn (BlogCategory $c) => [
                'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug,
                'description' => $c->description, 'posts_count' => (int) $c->posts_count,
            ]);

        return response()->json(['data' => $items]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $this->validateCategory($request);
        $category = BlogCategory::query()->create($data);

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(Request $request, BlogCategory $category): JsonResponse
    {
        $category->update($this->validateCategory($request, $category));

        return response()->json(['data' => $category]);
    }

    /** Xóa danh mục: các bài thuộc danh mục chuyển về "Chưa phân loại" (category_id = null). */
    public function destroyCategory(BlogCategory $category): JsonResponse
    {
        $category->delete();

        return response()->json(['message' => __('Đã xóa danh mục.')]);
    }

    /** @return array{name: string, slug: string, description: ?string} */
    private function validateCategory(Request $request, ?BlogCategory $category = null): array
    {
        $request->merge([
            'slug' => Slug::make(trim((string) ($request->input('slug') ?: $request->input('name'))), 120),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => ['required', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_categories', 'slug')->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'slug.unique' => __('Slug danh mục đã tồn tại.'),
            'slug.required' => __('Tên danh mục cần có chữ hoặc số.'),
        ], ['name' => __('tên danh mục'), 'description' => __('mô tả')]);

        $data['name'] = trim($data['name']);

        return $data;
    }

    /* -------------------------------- Thẻ --------------------------------- */

    public function tags(): JsonResponse
    {
        $items = BlogTag::query()->withCount('posts')->orderBy('name')->get()
            ->map(fn (BlogTag $t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'posts_count' => (int) $t->posts_count]);

        return response()->json(['data' => $items]);
    }

    public function storeTag(Request $request): JsonResponse
    {
        $tag = BlogTag::query()->create($this->validateTag($request));

        return response()->json(['data' => $tag], 201);
    }

    public function updateTag(Request $request, BlogTag $tag): JsonResponse
    {
        $tag->update($this->validateTag($request, $tag));

        return response()->json(['data' => $tag]);
    }

    public function destroyTag(BlogTag $tag): JsonResponse
    {
        $tag->delete();

        return response()->json(['message' => __('Đã xóa thẻ.')]);
    }

    /** @return array{name: string, slug: string} */
    private function validateTag(Request $request, ?BlogTag $tag = null): array
    {
        $request->merge(['slug' => Slug::make(trim((string) ($request->input('slug') ?: $request->input('name'))), 90)]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_tags', 'slug')->ignore($tag?->id)],
        ], [
            'slug.unique' => __('Thẻ này đã tồn tại.'),
            'slug.required' => __('Tên thẻ cần có chữ hoặc số.'),
        ], ['name' => __('tên thẻ')]);

        $data['name'] = trim($data['name']);

        return $data;
    }
}

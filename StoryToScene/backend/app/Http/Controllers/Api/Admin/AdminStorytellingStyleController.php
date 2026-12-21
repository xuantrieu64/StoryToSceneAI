<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminStorytellingStyleRequest;
use App\Http\Requests\Admin\UpdateAdminStorytellingStyleRequest;
use App\Http\Resources\Admin\AdminStorytellingStyleResource;
use App\Models\StorytellingStyle;
use App\Services\Admin\AdminStyleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị danh mục Phong cách kể chuyện (auth:sanctum + admin). */
class AdminStorytellingStyleController extends Controller
{
    public function __construct(private readonly AdminStyleService $styles) {}

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => $this->styles->getStats(AdminStyleService::KIND_STORYTELLING),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
        ]);

        return AdminStorytellingStyleResource::collection(
            $this->styles->listStyles(AdminStyleService::KIND_STORYTELLING, $filters)
        );
    }

    public function show(StorytellingStyle $storytellingStyle): AdminStorytellingStyleResource
    {
        return new AdminStorytellingStyleResource($this->styles->loadProjectCount($storytellingStyle));
    }

    public function store(StoreAdminStorytellingStyleRequest $request): JsonResponse
    {
        $created = $this->styles->createStyle(
            AdminStyleService::KIND_STORYTELLING,
            $request->validated(),
            $request->file('image'),
            $request->user(),
            $request->ip(),
        );

        return (new AdminStorytellingStyleResource($created))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminStorytellingStyleRequest $request, StorytellingStyle $storytellingStyle): AdminStorytellingStyleResource
    {
        $updated = $this->styles->updateStyle(
            AdminStyleService::KIND_STORYTELLING,
            $storytellingStyle,
            $request->validated(),
            $request->file('image'),
            $request->user(),
            $request->ip(),
        );

        return new AdminStorytellingStyleResource($updated);
    }

    public function toggle(Request $request, StorytellingStyle $storytellingStyle): AdminStorytellingStyleResource
    {
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->styles->toggleStatus(
            AdminStyleService::KIND_STORYTELLING,
            $storytellingStyle,
            array_key_exists('is_active', $data) && $data['is_active'] !== null ? (bool) $data['is_active'] : null,
            $request->user(),
            $request->ip(),
        );

        return new AdminStorytellingStyleResource($updated);
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1', 'max:500'],
            'ordered_ids.*' => ['required', 'integer', 'distinct', 'exists:storytelling_styles,id'],
        ]);

        $this->styles->reorderStyles(
            AdminStyleService::KIND_STORYTELLING,
            array_map('intval', $data['ordered_ids']),
            $request->user(),
            $request->ip(),
        );

        return response()->json(['message' => __('Đã cập nhật thứ tự phong cách kể chuyện.')]);
    }

    public function destroy(Request $request, StorytellingStyle $storytellingStyle): JsonResponse
    {
        $this->styles->deleteStyle(
            AdminStyleService::KIND_STORYTELLING,
            $storytellingStyle,
            $request->user(),
            $request->ip(),
        );

        return response()->json(['message' => __('Đã xóa phong cách kể chuyện.')]);
    }
}

<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminVisualStyleRequest;
use App\Http\Requests\Admin\UpdateAdminVisualStyleRequest;
use App\Http\Resources\Admin\AdminVisualStyleResource;
use App\Models\VisualStyle;
use App\Services\Admin\AdminStyleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị danh mục Phong cách hình ảnh (auth:sanctum + admin). */
class AdminVisualStyleController extends Controller
{
    public function __construct(private readonly AdminStyleService $styles) {}

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => $this->styles->getStats(AdminStyleService::KIND_VISUAL),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
        ]);

        return AdminVisualStyleResource::collection(
            $this->styles->listStyles(AdminStyleService::KIND_VISUAL, $filters)
        );
    }

    public function show(VisualStyle $visualStyle): AdminVisualStyleResource
    {
        return new AdminVisualStyleResource($this->styles->loadProjectCount($visualStyle));
    }

    public function store(StoreAdminVisualStyleRequest $request): JsonResponse
    {
        $created = $this->styles->createStyle(
            AdminStyleService::KIND_VISUAL,
            $request->validated(),
            $request->file('image'),
            $request->user(),
            $request->ip(),
        );

        return (new AdminVisualStyleResource($created))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminVisualStyleRequest $request, VisualStyle $visualStyle): AdminVisualStyleResource
    {
        $updated = $this->styles->updateStyle(
            AdminStyleService::KIND_VISUAL,
            $visualStyle,
            $request->validated(),
            $request->file('image'),
            $request->user(),
            $request->ip(),
        );

        return new AdminVisualStyleResource($updated);
    }

    public function toggle(Request $request, VisualStyle $visualStyle): AdminVisualStyleResource
    {
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->styles->toggleStatus(
            AdminStyleService::KIND_VISUAL,
            $visualStyle,
            array_key_exists('is_active', $data) && $data['is_active'] !== null ? (bool) $data['is_active'] : null,
            $request->user(),
            $request->ip(),
        );

        return new AdminVisualStyleResource($updated);
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1', 'max:500'],
            'ordered_ids.*' => ['required', 'integer', 'distinct', 'exists:visual_styles,id'],
        ]);

        $this->styles->reorderStyles(
            AdminStyleService::KIND_VISUAL,
            array_map('intval', $data['ordered_ids']),
            $request->user(),
            $request->ip(),
        );

        return response()->json(['message' => __('Đã cập nhật thứ tự phong cách hình ảnh.')]);
    }

    public function destroy(Request $request, VisualStyle $visualStyle): JsonResponse
    {
        $this->styles->deleteStyle(
            AdminStyleService::KIND_VISUAL,
            $visualStyle,
            $request->user(),
            $request->ip(),
        );

        return response()->json(['message' => __('Đã xóa phong cách hình ảnh.')]);
    }
}

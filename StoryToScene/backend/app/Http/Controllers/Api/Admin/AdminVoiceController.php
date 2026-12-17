<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminVoiceRequest;
use App\Http\Requests\Admin\UpdateAdminVoiceRequest;
use App\Http\Resources\Admin\AdminVoiceResource;
use App\Models\TtsVoice;
use App\Services\Admin\AdminVoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị danh mục giọng nói AI (yêu cầu auth:sanctum + admin). */
class AdminVoiceController extends Controller
{
    public function __construct(private readonly AdminVoiceService $voices)
    {
    }

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => $this->voices->getStats(),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'gender' => ['nullable', 'string', Rule::in(TtsVoice::GENDERS)],
            'language' => ['nullable', 'string', 'max:20'],
            'provider' => ['nullable', 'string', Rule::in(TtsVoice::PROVIDERS)],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return AdminVoiceResource::collection($this->voices->listVoices($filters));
    }

    public function show(TtsVoice $voice): AdminVoiceResource
    {
        return new AdminVoiceResource($voice->loadCount(['projects', 'assets', 'shotAudios']));
    }

    public function store(StoreAdminVoiceRequest $request): JsonResponse
    {
        $created = $this->voices->createVoice($request->validated(), $request->user(), $request->ip());

        return (new AdminVoiceResource($created))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminVoiceRequest $request, TtsVoice $voice): AdminVoiceResource
    {
        $updated = $this->voices->updateVoice($voice, $request->validated(), $request->user(), $request->ip());

        return new AdminVoiceResource($updated);
    }

    public function toggle(Request $request, TtsVoice $voice): AdminVoiceResource
    {
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->voices->toggleStatus(
            $voice,
            array_key_exists('is_active', $data) ? (bool) $data['is_active'] : null,
            $request->user(),
            $request->ip(),
        );

        return new AdminVoiceResource($updated);
    }

    public function destroy(Request $request, TtsVoice $voice): JsonResponse
    {
        $this->voices->deleteVoice($voice, $request->user(), $request->ip());

        return response()->json(['message' => __('Đã xóa giọng nói khỏi danh mục.')]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1', 'max:500'],
            'ordered_ids.*' => ['required', 'integer', 'distinct', 'exists:tts_voices,id'],
        ]);

        $this->voices->reorderVoices(
            array_map('intval', $data['ordered_ids']),
            $request->user(),
            $request->ip(),
        );

        return response()->json(['message' => __('Đã cập nhật thứ tự giọng nói.')]);
    }

    public function bulkAction(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'action' => ['required', 'string', Rule::in(['activate', 'deactivate', 'delete'])],
        ]);

        $result = $this->voices->bulkAction(
            array_map('intval', $data['ids']),
            $data['action'],
            $request->user(),
            $request->ip(),
        );

        return response()->json([
            'message' => __('Đã xử lý :count giọng nói.', ['count' => $result['affected']]),
            ...$result,
        ]);
    }

    public function uploadPreview(Request $request): JsonResponse
    {
        $request->validate([
            'audio' => ['required', 'file', 'mimes:mp3,wav,ogg,m4a,aac,webm', 'max:10240'],
        ]);

        $uploaded = $this->voices->uploadPreview($request->file('audio'));

        return response()->json(['data' => $uploaded], 201);
    }

    public function syncResona(Request $request): JsonResponse
    {
        $count = $this->voices->syncFromResona($request->user(), $request->ip());

        return response()->json([
            'message' => __('Đã đồng bộ :count giọng nói từ Resona.', ['count' => $count]),
            'synced' => $count,
        ]);
    }
}

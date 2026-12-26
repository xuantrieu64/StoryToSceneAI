<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Character\ApproveCharacterImageRequest;
use App\Http\Requests\Character\GenerateCharacterImageRequest;
use App\Http\Requests\Character\StoreCharacterRequest;
use App\Http\Requests\Character\UpdateCharacterRequest;
use App\Http\Resources\ProjectAssetImageResource;
use App\Http\Resources\ProjectAssetResource;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Services\Character\CharacterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CharacterController extends Controller
{
    public function __construct(private CharacterService $characterService) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $result = $this->characterService->listCharacters($request->user(), $project);

        return response()->json([
            'data' => [
                'characters' => ProjectAssetResource::collection($result['characters']),
                'quota' => $result['quota'],
                'image_ai_configured' => $result['image_ai_configured'],
            ],
        ]);
    }

    public function store(StoreCharacterRequest $request, Project $project): JsonResponse
    {
        $asset = $this->characterService->createCharacter(
            $request->user(),
            $project,
            $request->validated()
        );

        return response()->json([
            'message' => "Đã thêm nhân vật “{$asset->name}”.",
            'data' => new ProjectAssetResource($asset),
        ], 201);
    }

    public function show(Request $request, Project $project, ProjectAsset $asset): JsonResponse
    {
        $result = $this->characterService->getCharacter($request->user(), $project, $asset);

        return response()->json([
            'data' => [
                'character' => new ProjectAssetResource($result['character']),
                'quota' => $result['quota'],
                'image_ai_configured' => $result['image_ai_configured'],
            ],
        ]);
    }

    public function update(UpdateCharacterRequest $request, Project $project, ProjectAsset $asset): JsonResponse
    {
        $updated = $this->characterService->updateCharacter(
            $request->user(),
            $project,
            $asset,
            $request->validated()
        );

        return response()->json([
            'message' => 'Đã cập nhật thông tin nhân vật.',
            'data' => new ProjectAssetResource($updated),
        ]);
    }

    public function generateImage(
        GenerateCharacterImageRequest $request,
        Project $project,
        ProjectAsset $asset
    ): JsonResponse {
        try {
            $payload = $request->validated();
            if ($request->hasFile('reference_image')) {
                $payload['reference_image'] = $request->file('reference_image');
            }

            $result = $this->characterService->generateImage(
                $request->user(),
                $project,
                $asset,
                $payload
            );

            return response()->json([
                'message' => "Đã tạo ảnh v{$result['image']->version_number}.",
                'data' => [
                    'character' => new ProjectAssetResource($result['character']),
                    'image' => new ProjectAssetImageResource($result['image']),
                    'quota' => $result['quota'],
                ],
            ], 201);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'cloudflare_image_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function approveImage(
        ApproveCharacterImageRequest $request,
        Project $project,
        ProjectAsset $asset
    ): JsonResponse {
        $updated = $this->characterService->approveImage(
            $request->user(),
            $project,
            $asset,
            (int) $request->validated('image_id')
        );

        return response()->json([
            'message' => 'Đã duyệt ảnh cho nhân vật.',
            'data' => new ProjectAssetResource($updated),
        ]);
    }

    public function destroy(Request $request, Project $project, ProjectAsset $asset): JsonResponse
    {
        $this->characterService->deleteCharacter($request->user(), $project, $asset);

        return response()->json([
            'message' => 'Đã xóa nhân vật.',
        ]);
    }
}

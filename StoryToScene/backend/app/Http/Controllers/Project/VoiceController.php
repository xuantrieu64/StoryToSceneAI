<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShotAudioResource;
use App\Http\Resources\StoryboardResource;
use App\Http\Resources\TtsVoiceResource;
use App\Models\Episode;
use App\Models\Project;
use App\Services\Storyboard\VoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class VoiceController extends Controller
{
    public function __construct(private VoiceService $voiceService)
    {
    }

    public function workspace(Request $request, Project $project): JsonResponse
    {
        $data = $this->voiceService->getWorkspaceData($request->user(), $project);

        return response()->json([
            'data' => [
                'voices' => TtsVoiceResource::collection($data['voices']),
                'target_language' => $data['target_language'],
                'narrator' => $data['narrator'],
                'characters' => $data['characters'],
                'quota' => $data['quota'],
                'elevenlabs_configured' => $data['elevenlabs_configured'],
            ],
        ]);
    }

    public function updateSetting(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'speaker_type' => ['required', 'string', Rule::in(['narrator', 'character'])],
            'asset_id' => ['nullable', 'integer', 'min:1'],
            'speaker_name' => ['nullable', 'string', 'max:120'],
            'tts_voice_id' => ['required', 'integer', Rule::exists('tts_voices', 'id')->where('is_active', true)],
            'speed_rate' => ['required', 'string', Rule::in(['slow', 'normal', 'fast'])],
        ]);

        $data = $this->voiceService->updateSpeakerSetting($request->user(), $project, $validated);

        return response()->json([
            'message' => 'Đã cập nhật thiết lập giọng đọc.',
            'data' => [
                'voices' => TtsVoiceResource::collection($data['voices']),
                'target_language' => $data['target_language'],
                'narrator' => $data['narrator'],
                'characters' => $data['characters'],
                'quota' => $data['quota'],
                'elevenlabs_configured' => $data['elevenlabs_configured'],
            ],
        ]);
    }

    public function generate(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $validated = $request->validate([
            'shot_numbers' => ['nullable', 'array'],
            'shot_numbers.*' => ['integer', 'min:1'],
        ]);

        try {
            $result = $this->voiceService->generateVoices(
                $request->user(),
                $project,
                $episode,
                $validated['shot_numbers'] ?? []
            );

            $count = $result['audios']->count();

            return response()->json([
                'message' => $count > 0
                    ? "Đã tạo {$count} đoạn giọng đọc bằng ElevenLabs."
                    : 'Tất cả câu thoại đã có giọng đọc mới nhất.',
                'data' => [
                    'storyboard' => new StoryboardResource($result['storyboard']),
                    'audios' => ShotAudioResource::collection($result['audios']),
                    'quota' => $result['quota'],
                    'skipped_due_to_quota' => $result['skipped_due_to_quota'],
                ],
            ], 201);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'elevenlabs_tts_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}

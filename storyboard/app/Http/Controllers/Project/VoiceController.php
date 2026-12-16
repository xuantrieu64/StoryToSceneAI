<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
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
                'resona_configured' => $data['resona_configured'],
                'elevenlabs_configured' => $data['resona_configured'],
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
                'resona_configured' => $data['resona_configured'],
                'elevenlabs_configured' => $data['resona_configured'],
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
            $aiJob = $this->voiceService->dispatchGenerateVoices(
                $request->user(),
                $project,
                $episode,
                $validated['shot_numbers'] ?? []
            );
            $aiJob = $aiJob->fresh() ?? $aiJob;

            return response()->json([
                'message' => 'Đã đưa tác vụ lồng tiếng vào hàng đợi xử lý.',
                'data' => [
                    'job_id' => (string) $aiJob->id,
                    'id' => (string) $aiJob->id,
                    'job_type' => $aiJob->job_type,
                    'status' => $aiJob->status,
                    'progress' => (int) $aiJob->progress,
                ],
            ], 202);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'resona_tts_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}

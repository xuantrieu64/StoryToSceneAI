<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\FinalVideoRender;
use App\Models\Project;
use App\Services\Storyboard\FinalVideoAssemblyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class FinalVideoController extends Controller
{
    public function __construct(
        private FinalVideoAssemblyService $assemblyService,
    ) {}

    public function index(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $renders = $this->assemblyService->listExports($request->user(), $project, $episode);

        return response()->json([
            'data' => $renders->map(fn (FinalVideoRender $r) => $this->formatRender($r))->values(),
        ]);
    }

    public function store(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $validated = $request->validate([
            'aspect' => ['nullable', 'string', 'in:16:9,9:16,1:1'],
            'resolution' => ['nullable', 'string', 'in:720p,1080p'],
            'quality' => ['nullable', 'string', 'in:draft,standard,high'],
            'burn_subtitles' => ['nullable', 'boolean'],
        ]);

        try {
            $render = $this->assemblyService->dispatchExport($request->user(), $project, $episode, $validated);

            return response()->json([
                'message' => 'Đã đưa tác vụ ghép xuất video hoàn chỉnh vào hàng đợi xử lý.',
                'data' => $this->formatRender($render),
            ], 202);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 'final_video_export_error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function show(Request $request, Project $project, Episode $episode, FinalVideoRender $render): JsonResponse
    {
        $found = $this->assemblyService->getExportStatus($request->user(), $project, $episode, $render);

        return response()->json([
            'data' => $this->formatRender($found),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRender(FinalVideoRender $render): array
    {
        $manifest = is_array($render->manifest_json) ? $render->manifest_json : [];

        return [
            'id' => (string) $render->id,
            'storyboard_id' => (string) $render->storyboard_id,
            'render_status' => $render->render_status,
            'progress_percent' => (int) $render->progress_percent,
            'external_job_id' => $render->external_job_id,
            'final_video_url' => $render->final_video_url,
            'srt_subtitle_url' => $render->srt_subtitle_url,
            'total_duration_seconds' => $render->total_duration_seconds !== null ? (float) $render->total_duration_seconds : null,
            'credits_consumed' => (int) $render->credits_consumed,
            'error_message' => $render->error_message,
            'settings' => $manifest['settings'] ?? null,
            'stats' => $manifest['stats'] ?? null,
            'rendered_at' => $render->rendered_at?->toIso8601String(),
            'created_at' => $render->created_at?->toIso8601String(),
            'updated_at' => $render->updated_at?->toIso8601String(),
        ];
    }
}

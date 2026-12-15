<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\Project;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScriptController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request->user()->id, $project);

        $episodes = $project->episodes()
            ->with([
                'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
                'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
            ])
            ->orderBy('episode_number')
            ->get();

        return response()->json([
            'data' => $episodes->map(fn (Episode $ep) => $this->formatEpisode($ep))->values(),
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request->user()->id, $project);

        $validated = $request->validate([
            'episode_number' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
        ]);

        $episode = DB::transaction(function () use ($request, $project, $validated) {
            $episode = Episode::updateOrCreate(
                [
                    'project_id' => $project->id,
                    'episode_number' => (int) $validated['episode_number'],
                ],
                [
                    'title' => trim($validated['title']),
                ]
            );

            $content = trim((string) ($validated['content'] ?? ''));
            if ($content !== '') {
                $this->createManualVersion($request->user()->id, $episode, $content);
            }

            return $episode->fresh([
                'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
                'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
            ]);
        });

        return response()->json([
            'message' => 'Đã tạo tập kịch bản.',
            'data' => $this->formatEpisode($episode),
        ], 201);
    }

    public function bulkStore(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request->user()->id, $project);

        $validated = $request->validate([
            'titles' => ['required', 'array', 'min:1'],
            'titles.*' => ['required', 'string', 'max:255'],
        ]);

        $created = DB::transaction(function () use ($project, $validated) {
            $nextNumber = ((int) $project->episodes()->max('episode_number')) + 1;
            $items = [];

            foreach ($validated['titles'] as $title) {
                $ep = Episode::create([
                    'project_id' => $project->id,
                    'episode_number' => $nextNumber++,
                    'title' => trim($title),
                ]);
                $items[] = $ep;
            }

            return $items;
        });

        return response()->json([
            'message' => 'Đã thêm ' . count($created) . ' tập kịch bản.',
            'data' => collect($created)->map(fn (Episode $ep) => $this->formatEpisode($ep))->values(),
        ], 201);
    }

    public function destroy(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $this->authorizeProject($request->user()->id, $project);
        if ($episode->project_id !== $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }

        $this->deleteEpisodes([$episode->id], $project);

        return response()->json(['message' => 'Đã xóa tập kịch bản.']);
    }

    public function bulkDestroy(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($request->user()->id, $project);

        $validated = $request->validate([
            'episode_ids' => ['required', 'array', 'min:1'],
            'episode_ids.*' => ['integer', 'min:1'],
        ]);

        $deleted = $this->deleteEpisodes($validated['episode_ids'], $project);

        return response()->json([
            'message' => "Đã xóa {$deleted} tập kịch bản.",
            'deleted_count' => $deleted,
        ]);
    }

    private function deleteEpisodes(array $episodeIds, Project $project): int
    {
        return DB::transaction(function () use ($episodeIds, $project) {
            $episodes = $project->episodes()->whereIn('id', $episodeIds)->get();
            foreach ($episodes as $ep) {
                $storyboard = $ep->storyboard()->first();
                if ($storyboard) {
                    $shotIds = $storyboard->shots()->pluck('id');
                    if ($shotIds->isNotEmpty()) {
                        DB::table('shot_assets')->whereIn('shot_id', $shotIds)->delete();
                        DB::table('shot_image_variants')->whereIn('shot_id', $shotIds)->delete();
                        $storyboard->shots()->delete();
                    }
                    $storyboard->delete();
                }

                $ep->update(['active_script_version_id' => null]);
                $versionIds = $ep->scriptVersions()->pluck('id');
                if ($versionIds->isNotEmpty()) {
                    $sceneIds = Scene::whereIn('script_version_id', $versionIds)->pluck('id');
                    if ($sceneIds->isNotEmpty()) {
                        ScriptLine::whereIn('scene_id', $sceneIds)->delete();
                        Scene::whereIn('id', $sceneIds)->delete();
                    }
                    ScriptVersion::whereIn('id', $versionIds)->delete();
                }

                $ep->delete();
            }

            return $episodes->count();
        });
    }

    private function createManualVersion(int $userId, Episode $episode, string $content): void
    {
        $nextVersion = ((int) $episode->scriptVersions()->max('version_number')) + 1;
        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => $nextVersion,
            'source' => 'manual',
            'note' => 'Tạo từ màn hình Kịch bản',
            'total_char_count' => mb_strlen($content),
            'created_by' => $userId,
        ]);

        $lines = preg_split('/\r\n?|\n/', $content) ?: [];
        $currentScene = Scene::create([
            'script_version_id' => $version->id,
            'scene_order' => 1,
            'title' => 'Cảnh 1',
        ]);
        $sceneOrder = 1;
        $lineOrder = 1;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^Cảnh\s+\d+\s*[.:]\s*(.+)$/iu', $line, $m)) {
                $sceneOrder++;
                $currentScene = Scene::create([
                    'script_version_id' => $version->id,
                    'scene_order' => $sceneOrder,
                    'title' => mb_substr(trim($m[1]), 0, 255),
                ]);
                $lineOrder = 1;
                continue;
            }

            if (str_starts_with($line, '△')) {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'action',
                    'content' => trim(mb_substr($line, 1)),
                ]);
            } elseif (preg_match('/^([^:]{1,40}):\s*(.+)$/u', $line, $dm)) {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'dialogue',
                    'speaker_name' => mb_substr(trim($dm[1]), 0, 120),
                    'content' => trim($dm[2]),
                ]);
            } else {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'action',
                    'content' => $line,
                ]);
            }
        }

        $episode->update(['active_script_version_id' => $version->id]);
    }

    private function formatEpisode(Episode $episode): array
    {
        $version = $episode->activeScriptVersion;
        $scenes = $version ? $version->scenes : collect();
        $blocks = [];

        $mappedScenes = $scenes->map(function (Scene $scene) use (&$blocks) {
            $blocks[] = "Cảnh {$scene->scene_order}. {$scene->title}";
            foreach ($scene->lines as $line) {
                if ($line->line_type === 'dialogue' && $line->speaker_name) {
                    $blocks[] = "{$line->speaker_name}: {$line->content}";
                } elseif ($line->line_type === 'narration') {
                    $blocks[] = "Lời dẫn: {$line->content}";
                } else {
                    $blocks[] = "△ {$line->content}";
                }
            }

            $parts = explode('·', (string) $scene->title);

            return [
                'id' => (string) $scene->id,
                'location' => trim($parts[0] ?? $scene->title),
                'time' => trim($parts[1] ?? ''),
                'summary' => $scene->description ?? '',
            ];
        })->values();

        return [
            'id' => (string) $episode->id,
            'episode' => (int) $episode->episode_number,
            'title' => $episode->title,
            'content' => implode("\n", $blocks),
            'scenes' => $mappedScenes,
            'createdAt' => $episode->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'updatedAt' => $episode->updated_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }

    private function authorizeProject(int $userId, Project $project): void
    {
        if ($project->user_id !== $userId) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }
}

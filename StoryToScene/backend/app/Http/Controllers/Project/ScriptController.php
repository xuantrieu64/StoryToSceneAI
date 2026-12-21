<?php

namespace App\Http\Controllers\Project;

use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\Project;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use App\Services\Storyboard\CascadeCleanupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScriptController extends Controller
{
    public function __construct(
        private CascadeCleanupService $cascadeCleanup,
    ) {}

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

    public function show(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $this->authorizeEpisode($request->user()->id, $project, $episode);

        $episode->load([
            'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
            'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
        ]);

        return response()->json([
            'data' => $this->formatEpisode($episode),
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
                $this->enforceScriptCharLimit($request->user(), $content);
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

    public function update(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $this->authorizeEpisode($request->user()->id, $project, $episode);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:60000'],
            'blocks' => ['nullable', 'array'],
            'blocks.*.id' => ['nullable', 'string', 'max:100'],
            'blocks.*.type' => ['required_with:blocks', 'string', 'in:scene,action,dialogue,transition'],
            'blocks.*.text' => ['nullable', 'string', 'max:10000'],
            'blocks.*.character' => ['nullable', 'string', 'max:120'],
        ]);

        $updated = DB::transaction(function () use ($request, $episode, $validated) {
            if (isset($validated['title']) && trim((string) $validated['title']) !== '') {
                $episode->update(['title' => trim((string) $validated['title'])]);
            }

            if (array_key_exists('blocks', $validated) && is_array($validated['blocks'])) {
                $blocksChars = collect($validated['blocks'])->sum(fn (array $b) => mb_strlen((string) ($b['text'] ?? '')));
                $rawChars = max(mb_strlen((string) ($validated['content'] ?? '')), $blocksChars);
                $this->enforceScriptCharLimit($request->user(), null, $rawChars);
                $this->createManualVersionFromBlocks(
                    $request->user()->id,
                    $episode,
                    $validated['blocks'],
                    (string) ($validated['content'] ?? '')
                );
            } elseif (array_key_exists('content', $validated)) {
                $content = (string) ($validated['content'] ?? '');
                $this->enforceScriptCharLimit($request->user(), $content);
                $this->createManualVersion(
                    $request->user()->id,
                    $episode,
                    $content
                );
            }

            return $episode->fresh([
                'activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
                'activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
            ]);
        });

        return response()->json([
            'message' => 'Đã lưu nội dung kịch bản.',
            'data' => $this->formatEpisode($updated),
        ]);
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
            'message' => 'Đã thêm '.count($created).' tập kịch bản.',
            'data' => collect($created)->map(fn (Episode $ep) => $this->formatEpisode($ep))->values(),
        ], 201);
    }

    public function destroy(Request $request, Project $project, Episode $episode): JsonResponse
    {
        $this->authorizeEpisode($request->user()->id, $project, $episode);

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
                $this->cascadeCleanup->deleteEpisode($ep);
            }

            return $episodes->count();
        });
    }

    /**
     * @param  array<int, array{id?: string|null, type: string, text?: string|null, character?: string|null}>  $blocks
     */
    private function createManualVersionFromBlocks(int $userId, Episode $episode, array $blocks, string $fallbackContent = ''): void
    {
        $cleanBlocks = [];
        foreach ($blocks as $block) {
            $type = (string) ($block['type'] ?? 'action');
            $text = trim((string) ($block['text'] ?? ''));
            $character = trim((string) ($block['character'] ?? ''));
            if ($text === '' && $character === '') {
                continue;
            }
            $cleanBlocks[] = [
                'type' => $type,
                'text' => $text,
                'character' => $character,
            ];
        }

        $totalChars = $fallbackContent !== '' ? mb_strlen($fallbackContent) : mb_strlen(
            collect($cleanBlocks)->map(fn (array $b) => $b['text'])->implode("\n")
        );

        $nextVersion = ((int) $episode->scriptVersions()->max('version_number')) + 1;
        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => $nextVersion,
            'source' => 'manual',
            'note' => 'Cập nhật từ Trình biên tập',
            'total_char_count' => $totalChars,
            'created_by' => $userId,
        ]);

        $currentScene = null;
        $sceneOrder = 0;
        $lineOrder = 1;

        foreach ($cleanBlocks as $block) {
            if ($block['type'] === 'scene') {
                $sceneOrder++;
                $currentScene = Scene::create([
                    'script_version_id' => $version->id,
                    'scene_order' => $sceneOrder,
                    'title' => mb_substr($block['text'] !== '' ? $block['text'] : "Cảnh {$sceneOrder}", 0, 255),
                ]);
                $lineOrder = 1;

                continue;
            }

            if ($currentScene === null) {
                $sceneOrder++;
                $currentScene = Scene::create([
                    'script_version_id' => $version->id,
                    'scene_order' => $sceneOrder,
                    'title' => "Cảnh {$sceneOrder}",
                ]);
                $lineOrder = 1;
            }

            if ($block['type'] === 'dialogue') {
                $speaker = $block['character'] !== '' ? mb_substr($block['character'], 0, 100) : 'Nhân vật';
                $lineType = mb_strtolower($speaker) === 'lời dẫn' ? 'narration' : 'dialogue';
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => $lineType,
                    'speaker_name' => $lineType === 'dialogue' ? $speaker : null,
                    'content' => $block['text'],
                ]);
            } elseif ($block['type'] === 'transition') {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'transition',
                    'content' => $block['text'],
                ]);
            } else {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'action',
                    'content' => $block['text'],
                ]);
            }
        }

        $episode->update(['active_script_version_id' => $version->id]);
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
        $currentScene = null;
        $sceneOrder = 0;
        $lineOrder = 1;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:Cảnh|Canh|Scene)\s*\d*\s*[.:\-–—]?\s*(.+)$/iu', $line, $m)) {
                $sceneOrder++;
                $currentScene = Scene::create([
                    'script_version_id' => $version->id,
                    'scene_order' => $sceneOrder,
                    'title' => mb_substr(trim($m[1]), 0, 255),
                ]);
                $lineOrder = 1;

                continue;
            }

            if ($currentScene === null) {
                $sceneOrder++;
                $currentScene = Scene::create([
                    'script_version_id' => $version->id,
                    'scene_order' => $sceneOrder,
                    'title' => "Cảnh {$sceneOrder}",
                ]);
                $lineOrder = 1;
            }

            if (preg_match('/^(?:chuyển cảnh|cắt sang|cắt cảnh|mờ dần|mờ vào|cut to|fade (?:in|out|to)|dissolve to)(?=[\s:.]|$)/iu', $line)) {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'transition',
                    'content' => $line,
                ]);
            } elseif (str_starts_with($line, '△')) {
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => 'action',
                    'content' => trim(mb_substr($line, 1)),
                ]);
            } elseif (preg_match('/^([^:：]{1,40})[:：]\s*(.+)$/u', $line, $dm)) {
                $speaker = trim($dm[1]);
                $isNarration = mb_strtolower($speaker) === 'lời dẫn';
                ScriptLine::create([
                    'scene_id' => $currentScene->id,
                    'line_order' => $lineOrder++,
                    'line_type' => $isNarration ? 'narration' : 'dialogue',
                    'speaker_name' => $isNarration ? null : mb_substr($speaker, 0, 100),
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
        $contentLines = [];
        $blocksPayload = [];

        $mappedScenes = $scenes->map(function (Scene $scene) use (&$contentLines, &$blocksPayload) {
            $sceneTitle = trim((string) $scene->title);
            $contentLines[] = "Cảnh {$scene->scene_order}. {$sceneTitle}";
            $blocksPayload[] = [
                'id' => "scene-{$scene->id}",
                'type' => 'scene',
                'text' => $sceneTitle,
            ];

            foreach ($scene->lines as $line) {
                if ($line->line_type === 'dialogue' && $line->speaker_name) {
                    $contentLines[] = "{$line->speaker_name}: {$line->content}";
                    $blocksPayload[] = [
                        'id' => "line-{$line->id}",
                        'type' => 'dialogue',
                        'character' => $line->speaker_name,
                        'text' => $line->content,
                    ];
                } elseif ($line->line_type === 'narration') {
                    $contentLines[] = "Lời dẫn: {$line->content}";
                    $blocksPayload[] = [
                        'id' => "line-{$line->id}",
                        'type' => 'dialogue',
                        'character' => 'Lời dẫn',
                        'text' => $line->content,
                    ];
                } elseif ($line->line_type === 'transition') {
                    $contentLines[] = $line->content;
                    $blocksPayload[] = [
                        'id' => "line-{$line->id}",
                        'type' => 'transition',
                        'text' => $line->content,
                    ];
                } else {
                    $contentLines[] = "△ {$line->content}";
                    $blocksPayload[] = [
                        'id' => "line-{$line->id}",
                        'type' => 'action',
                        'text' => $line->content,
                    ];
                }
            }

            $parts = explode('·', $sceneTitle);

            return [
                'id' => (string) $scene->id,
                'location' => trim($parts[0] ?? $sceneTitle),
                'time' => trim($parts[1] ?? ''),
                'summary' => $scene->description ?? '',
            ];
        })->values();

        return [
            'id' => (string) $episode->id,
            'episode' => (int) $episode->episode_number,
            'title' => $episode->title,
            'content' => implode("\n", $contentLines),
            'blocks' => $blocksPayload,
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

    private function authorizeEpisode(int $userId, Project $project, Episode $episode): void
    {
        $this->authorizeProject($userId, $project);
        if ($episode->project_id !== $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }

    private function enforceScriptCharLimit($user, ?string $content, ?int $explicitChars = null): void
    {
        $plan = $user->currentPlan();
        $maxChars = (int) ($plan?->max_script_chars ?? 0);
        $actualChars = $explicitChars ?? mb_strlen((string) $content);

        if ($maxChars > 0 && $actualChars > $maxChars) {
            throw new QuotaExceededException(
                "Kịch bản ({$actualChars} ký tự) vượt quá giới hạn {$maxChars} ký tự của gói {$plan?->name}. Vui lòng nâng cấp gói hoặc rút gọn nội dung."
            );
        }
    }
}

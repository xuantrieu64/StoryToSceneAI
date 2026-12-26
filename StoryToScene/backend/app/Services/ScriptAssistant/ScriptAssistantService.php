<?php

namespace App\Services\ScriptAssistant;

use App\Models\AdaptationStrategy;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiModel;
use App\Models\Episode;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\ProviderGuardService;
use App\Services\Storyboard\CascadeCleanupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ScriptAssistantService
{
    public function __construct(
        private GeminiService $geminiService,
        private AiQuotaService $aiQuotaService,
        private ?CascadeCleanupService $cascadeCleanup = null,
        private ?ProviderGuardService $providerGuard = null,
    ) {}

    public function getWorkspaceState(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        $conversation = $this->getOrCreateConversation($user, $project);

        $messages = $conversation->messages()
            ->orderBy('id')
            ->get()
            ->map(fn (AiMessage $msg) => [
                'id' => (string) $msg->id,
                'sender' => $msg->sender,
                'text' => $msg->message_text,
                'structured_data' => $msg->structured_data_json,
                'created_at' => $msg->created_at?->toIso8601String(),
            ])
            ->values();

        $project->load([
            'adaptationStrategy',
            'episodes' => fn ($q) => $q->orderBy('episode_number'),
            'episodes.activeScriptVersion.scenes' => fn ($q) => $q->orderBy('scene_order'),
            'episodes.activeScriptVersion.scenes.lines' => fn ($q) => $q->orderBy('line_order'),
        ]);

        $outlineEpisodes = $project->episodes->map(fn (Episode $ep) => [
            'id' => (string) $ep->id,
            'episode_number' => (int) $ep->episode_number,
            'title' => $ep->title,
            'plot_twist' => $ep->plot_twist,
            'cliffhanger' => $ep->cliffhanger,
        ])->values();

        $strategy = $project->adaptationStrategy ? [
            'target_episode_count' => $project->adaptationStrategy->target_episode_count,
            'episode_min_seconds' => $project->adaptationStrategy->episode_min_seconds,
            'episode_max_seconds' => $project->adaptationStrategy->episode_max_seconds,
            'pacing' => $project->adaptationStrategy->pacing,
            'narrative_voice' => $project->adaptationStrategy->narrative_voice,
            'retained_elements' => $project->adaptationStrategy->retained_elements,
        ] : null;

        $scripts = $project->episodes
            ->filter(fn (Episode $ep) => $ep->activeScriptVersion !== null)
            ->map(fn (Episode $ep) => $this->formatEpisodeScript($ep))
            ->values();

        return [
            'conversation' => [
                'id' => (string) $conversation->id,
                'assistant_type' => $conversation->assistant_type,
            ],
            'messages' => $messages,
            'outline' => [
                'logline' => $project->logline ?? '',
                'episodes' => $outlineEpisodes,
            ],
            'strategy' => $strategy,
            'scripts' => $scripts,
            'quota' => $this->aiQuotaService->formatQuotaSummary($user),
            'gemini_configured' => $this->geminiService->isConfigured(),
        ];
    }

    public function sendMessage(User $user, Project $project, string $messageText): array
    {
        $this->authorizeProject($user, $project);

        return Cache::lock("ai_chat:user:{$user->id}", 30)->block(10, function () use ($user, $project, $messageText) {
            $guard = $this->providerGuard ?? app(ProviderGuardService::class);
            $chatModel = $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');

            // Kiểm tra hạn mức AI Chat theo gói (plans.daily_ai_chats_limit) trước khi gọi Gemini
            $this->aiQuotaService->ensureCanChat($user);

            $conversation = $this->getOrCreateConversation($user, $project);

            $history = $conversation->messages()
                ->orderByDesc('id')
                ->limit(16)
                ->get()
                ->reverse()
                ->map(fn (AiMessage $msg) => [
                    'role' => $msg->sender === 'assistant' ? 'assistant' : 'user',
                    'text' => $msg->message_text,
                ])
                ->values()
                ->all();

            $history[] = ['role' => 'user', 'text' => $messageText];

            $systemPrompt = $this->buildSystemPrompt($project);

            // Gọi Gemini API trước; nếu lỗi thì không trừ lượt AI Chat của người dùng
            try {
                $aiPayload = $this->geminiService->generateStructuredScriptResponse($systemPrompt, $history, $chatModel?->model_code);
            } catch (\Throwable $e) {
                $guard->recordUsageFailure([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'provider_id' => $chatModel?->provider_id,
                    'provider_name' => $chatModel?->provider?->provider_name ?? 'gemini',
                    'model_id' => $chatModel?->id,
                    'task_type' => AiModel::TASK_CHAT,
                    'error_message' => $e->getMessage(),
                ]);

                throw $e;
            }

            $reply = trim((string) ($aiPayload['reply'] ?? 'Đã cập nhật nội dung kịch bản theo yêu cầu của bạn.'));

            DB::transaction(function () use ($user, $project, $conversation, $messageText, $aiPayload, $reply, $chatModel) {
                AiMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender' => 'user',
                    'message_text' => $messageText,
                    'status' => 'completed',
                ]);

                if (! empty($aiPayload['outline']) && is_array($aiPayload['outline'])) {
                    $this->persistOutline($project, $aiPayload['outline']);
                }

                if (! empty($aiPayload['strategy']) && is_array($aiPayload['strategy'])) {
                    $this->persistStrategy($project, $aiPayload['strategy']);
                }

                if (! empty($aiPayload['scripts']) && is_array($aiPayload['scripts'])) {
                    $this->persistScripts($user, $project, $aiPayload['scripts']);
                }

                if (! empty($aiPayload['anchors']) && is_array($aiPayload['anchors'])) {
                    $this->persistAnchors($project, $aiPayload['anchors']);
                }

                if ($project->context === null && ! empty($aiPayload['context_suggestion']) && is_array($aiPayload['context_suggestion'])) {
                    $rawCtx = $aiPayload['context_suggestion'];
                    $ctxFields = array_filter([
                        'era' => isset($rawCtx['era']) ? mb_substr(trim((string) $rawCtx['era']), 0, 255) : null,
                        'place' => isset($rawCtx['place']) ? mb_substr(trim((string) $rawCtx['place']), 0, 500) : null,
                        'people' => isset($rawCtx['people']) ? mb_substr(trim((string) $rawCtx['people']), 0, 500) : null,
                        'costume' => isset($rawCtx['costume']) ? mb_substr(trim((string) $rawCtx['costume']), 0, 500) : null,
                        'architecture' => isset($rawCtx['architecture']) ? mb_substr(trim((string) $rawCtx['architecture']), 0, 500) : null,
                        'signage_text' => isset($rawCtx['signage_text']) ? mb_substr(trim((string) $rawCtx['signage_text']), 0, 255) : null,
                        'life_details' => isset($rawCtx['life_details']) ? mb_substr(trim((string) $rawCtx['life_details']), 0, 500) : null,
                        'negative_prompt' => isset($rawCtx['negative_prompt']) ? mb_substr(trim((string) $rawCtx['negative_prompt']), 0, 2000) : null,
                        'source' => 'ai',
                    ], fn ($v) => $v !== null && $v !== '');

                    if (count($ctxFields) > 1) {
                        $project->context()->create($ctxFields);
                    }
                }

                AiMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender' => 'assistant',
                    'message_text' => $reply,
                    'structured_data_json' => array_intersect_key($aiPayload, array_flip(['outline', 'strategy', 'scripts', 'anchors'])),
                    'status' => 'completed',
                ]);

                // Trừ 1 lượt AI Chat vào user_quotas.used_ai_chats và ghi usage_logs
                $this->aiQuotaService->consumeChatTurn($user, $project->id, [
                    'model' => $chatModel?->model_code ?? config('services.gemini.model'),
                    'conversation_id' => $conversation->id,
                ]);
            });

            return $this->getWorkspaceState($user, $project);
        });
    }

    public function updateOutline(User $user, Project $project, array $data): array
    {
        $this->authorizeProject($user, $project);

        DB::transaction(function () use ($project, $data) {
            $this->persistOutline($project, $data);
        });

        return $this->getWorkspaceState($user, $project);
    }

    public function updateStrategy(User $user, Project $project, array $data): array
    {
        $this->authorizeProject($user, $project);

        DB::transaction(function () use ($project, $data) {
            $this->persistStrategy($project, $data);
        });

        return $this->getWorkspaceState($user, $project);
    }

    public function updateEpisodeScript(User $user, Project $project, Episode $episode, array $data): array
    {
        $this->authorizeEpisode($user, $project, $episode);

        DB::transaction(function () use ($user, $episode, $data) {
            if (isset($data['title']) && trim((string) $data['title']) !== '') {
                $episode->update(['title' => mb_substr(trim((string) $data['title']), 0, 255)]);
            }

            $scenesInput = $data['scenes'] ?? null;
            if (! is_array($scenesInput) && isset($data['content'])) {
                $scenesInput = $this->parsePlainTextToScenes((string) $data['content']);
            }

            if (is_array($scenesInput)) {
                $this->createScriptVersionForEpisode($user, $episode, $scenesInput, 'manual', 'Chỉnh sửa từ Trợ lý kịch bản');
            }
        });

        return $this->getWorkspaceState($user, $project);
    }

    public function deleteEpisode(User $user, Project $project, Episode $episode): array
    {
        $this->authorizeEpisode($user, $project, $episode);

        DB::transaction(function () use ($episode) {
            ($this->cascadeCleanup ?? app(CascadeCleanupService::class))->deleteEpisode($episode);
        });

        return $this->getWorkspaceState($user, $project);
    }

    public function handleMemoryAction(User $user, Project $project, string $action): array
    {
        $this->authorizeProject($user, $project);

        $conversation = $this->getOrCreateConversation($user, $project);

        DB::transaction(function () use ($project, $conversation, $action) {
            if ($action === 'clearMessages' || $action === 'clearAll') {
                $conversation->messages()->delete();
            }

            if ($action === 'clearSummary' || $action === 'clearAll') {
                $project->update(['logline' => null]);
                $project->adaptationStrategy()->delete();
            }

            if ($action === 'clearAll') {
                $cleanup = $this->cascadeCleanup ?? app(CascadeCleanupService::class);
                foreach ($project->episodes()->get() as $episode) {
                    $cleanup->deleteEpisode($episode);
                }
            }
        });

        return $this->getWorkspaceState($user, $project);
    }

    private function getOrCreateConversation(User $user, Project $project): AiConversation
    {
        return AiConversation::firstOrCreate(
            [
                'project_id' => $project->id,
                'user_id' => $user->id,
                'assistant_type' => 'script_assistant',
            ]
        );
    }

    private function persistOutline(Project $project, array $outline): void
    {
        if (array_key_exists('logline', $outline)) {
            $project->update([
                'logline' => filled($outline['logline']) ? trim((string) $outline['logline']) : null,
            ]);
        }

        if (! empty($outline['episodes']) && is_array($outline['episodes'])) {
            $keptNumbers = [];

            foreach ($outline['episodes'] as $idx => $epData) {
                $epNumber = (int) ($epData['episode_number'] ?? ($idx + 1));
                $keptNumbers[] = $epNumber;

                Episode::updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'episode_number' => $epNumber,
                    ],
                    [
                        'title' => mb_substr(trim((string) ($epData['title'] ?? "Tập {$epNumber}")), 0, 255),
                        'plot_twist' => isset($epData['plot_twist']) ? trim((string) $epData['plot_twist']) : null,
                        'cliffhanger' => isset($epData['cliffhanger']) ? trim((string) $epData['cliffhanger']) : null,
                    ]
                );
            }

            // Chỉ xóa tập dư thừa nếu AI/user cập nhật toàn bộ khung truyện
            $project->episodes()
                ->whereNotIn('episode_number', $keptNumbers)
                ->whereNull('active_script_version_id')
                ->delete();
        }
    }

    private function persistStrategy(Project $project, array $strategy): void
    {
        AdaptationStrategy::updateOrCreate(
            ['project_id' => $project->id],
            [
                'target_episode_count' => isset($strategy['target_episode_count']) ? (int) $strategy['target_episode_count'] : null,
                'episode_min_seconds' => isset($strategy['episode_min_seconds']) ? (int) $strategy['episode_min_seconds'] : null,
                'episode_max_seconds' => isset($strategy['episode_max_seconds']) ? (int) $strategy['episode_max_seconds'] : null,
                'pacing' => isset($strategy['pacing']) ? trim((string) $strategy['pacing']) : null,
                'narrative_voice' => isset($strategy['narrative_voice']) ? trim((string) $strategy['narrative_voice']) : null,
                'retained_elements' => isset($strategy['retained_elements']) ? trim((string) $strategy['retained_elements']) : null,
            ]
        );
    }

    private function persistScripts(User $user, Project $project, array $scripts): void
    {
        foreach ($scripts as $idx => $scriptData) {
            if (! is_array($scriptData)) {
                continue;
            }

            $epNumber = (int) ($scriptData['episode_number'] ?? ($idx + 1));
            $episode = Episode::firstOrCreate(
                [
                    'project_id' => $project->id,
                    'episode_number' => $epNumber,
                ],
                [
                    'title' => mb_substr(trim((string) ($scriptData['title'] ?? "Tập {$epNumber}")), 0, 255),
                ]
            );

            if (! empty($scriptData['title'])) {
                $episode->update(['title' => mb_substr(trim((string) $scriptData['title']), 0, 255)]);
            }

            $scenes = $scriptData['scenes'] ?? [];
            if (is_array($scenes) && ! empty($scenes)) {
                $this->createScriptVersionForEpisode($user, $episode, $scenes, 'ai', 'Tạo bởi Trợ lý kịch bản Gemini');
            }
        }
    }

    private function persistAnchors(Project $project, array $anchors): void
    {
        foreach ($anchors as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = trim(preg_replace('/\s+/u', ' ', (string) ($item['name'] ?? '')) ?? '');
            if ($name === '') {
                continue;
            }

            $rawType = strtolower(trim((string) ($item['asset_type'] ?? 'character')));
            $assetType = in_array($rawType, ['character', 'prop'], true) ? $rawType : 'character';
            $traitsVi = trim((string) ($item['anchor_traits_vi'] ?? ($item['description'] ?? '')));
            $traitsEn = trim((string) ($item['anchor_traits_en'] ?? ''));

            if ($traitsVi === '' && $traitsEn === '') {
                continue;
            }

            $rawRole = strtolower(trim((string) ($item['role_type'] ?? '')));
            $resolvedRole = match (true) {
                $assetType === 'prop' => 'key_prop',
                in_array($rawRole, ['protagonist', 'supporting', 'antagonist'], true) => $rawRole,
                $idx < 2 => 'protagonist',
                default => 'supporting',
            };

            /** @var ProjectAsset|null $existing */
            $existing = $project->assets()
                ->where('asset_type', $assetType)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
                ->first();

            if ($existing) {
                $meta = is_array($existing->lock_metadata_json) ? $existing->lock_metadata_json : [];
                if ($traitsVi !== '') {
                    $meta['anchor_traits_vi'] = mb_substr($traitsVi, 0, 500);
                }
                if ($traitsEn !== '') {
                    $meta['anchor_traits_en'] = mb_substr($traitsEn, 0, 500);
                }

                $updates = ['lock_metadata_json' => $meta];
                if (! $existing->is_locked && trim((string) $existing->description) === '' && $traitsVi !== '') {
                    $updates['description'] = $traitsVi;
                }
                if ($assetType === 'character' && in_array($rawRole, ['protagonist', 'antagonist'], true) && $existing->role_type !== $rawRole) {
                    $updates['role_type'] = $rawRole;
                }
                $existing->update($updates);

                continue;
            }

            ProjectAsset::create([
                'project_id' => $project->id,
                'asset_type' => $assetType,
                'name' => mb_substr($name, 0, 100),
                'role_type' => $resolvedRole,
                'description' => $traitsVi !== '' ? $traitsVi : $traitsEn,
                'is_locked' => false,
                'lock_metadata_json' => array_filter([
                    'anchor_traits_vi' => $traitsVi !== '' ? mb_substr($traitsVi, 0, 500) : null,
                    'anchor_traits_en' => $traitsEn !== '' ? mb_substr($traitsEn, 0, 500) : null,
                ]),
            ]);
        }
    }

    private function createScriptVersionForEpisode(User $user, Episode $episode, array $scenesInput, string $source, string $note): ScriptVersion
    {
        $nextVersion = ((int) $episode->scriptVersions()->max('version_number')) + 1;

        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => $nextVersion,
            'source' => $source,
            'note' => $note,
            'total_char_count' => 0,
            'created_by' => $user->id,
        ]);

        $totalChars = 0;

        foreach ($scenesInput as $sceneIdx => $sceneData) {
            if (! is_array($sceneData)) {
                continue;
            }

            $sceneOrder = (int) ($sceneData['scene_order'] ?? ($sceneIdx + 1));
            $title = trim((string) ($sceneData['title'] ?? ''));
            if ($title === '') {
                $location = trim((string) ($sceneData['location'] ?? ''));
                $time = trim((string) ($sceneData['time'] ?? ''));
                $title = trim(implode(' · ', array_filter([$location, $time])));
            }
            if ($title === '') {
                $title = "Cảnh {$sceneOrder}";
            }

            $scene = Scene::create([
                'script_version_id' => $version->id,
                'scene_order' => $sceneOrder,
                'title' => mb_substr($title, 0, 255),
                'description' => isset($sceneData['description']) ? trim((string) $sceneData['description']) : null,
            ]);

            $totalChars += mb_strlen($scene->title);
            $lines = $sceneData['lines'] ?? [];

            if (is_array($lines)) {
                foreach ($lines as $lineIdx => $lineData) {
                    if (! is_array($lineData)) {
                        continue;
                    }
                    $content = trim((string) ($lineData['content'] ?? ''));
                    if ($content === '') {
                        continue;
                    }

                    $lineType = in_array($lineData['line_type'] ?? '', ['action', 'dialogue', 'narration'], true)
                        ? $lineData['line_type']
                        : 'action';

                    $speaker = isset($lineData['speaker_name']) && trim((string) $lineData['speaker_name']) !== ''
                        ? mb_substr(trim((string) $lineData['speaker_name']), 0, 100)
                        : null;

                    $delivery = isset($lineData['delivery']) && trim((string) $lineData['delivery']) !== ''
                        ? mb_substr(trim((string) $lineData['delivery']), 0, 100)
                        : null;

                    ScriptLine::create([
                        'scene_id' => $scene->id,
                        'line_order' => (int) ($lineData['line_order'] ?? ($lineIdx + 1)),
                        'line_type' => $lineType,
                        'speaker_name' => $speaker,
                        'delivery' => $delivery,
                        'content' => $content,
                    ]);

                    $totalChars += mb_strlen($content);
                }
            }
        }

        $version->update(['total_char_count' => $totalChars]);
        $episode->update(['active_script_version_id' => $version->id]);

        return $version;
    }

    private function formatEpisodeScript(Episode $episode): array
    {
        $version = $episode->activeScriptVersion;
        $scenes = $version ? $version->scenes : collect();

        $textBlocks = [];
        $formattedScenes = $scenes->map(function (Scene $scene) use (&$textBlocks) {
            $textBlocks[] = "Cảnh {$scene->scene_order}. {$scene->title}";

            $lines = $scene->lines->map(function (ScriptLine $line) use (&$textBlocks) {
                if ($line->line_type === 'dialogue' && $line->speaker_name) {
                    $deliveryPrefix = $line->delivery ? "({$line->delivery}) " : '';
                    $textBlocks[] = "{$line->speaker_name}: {$deliveryPrefix}{$line->content}";
                } elseif ($line->line_type === 'narration') {
                    $textBlocks[] = "Lời dẫn: {$line->content}";
                } else {
                    $textBlocks[] = "△ {$line->content}";
                }

                return [
                    'id' => (string) $line->id,
                    'line_order' => (int) $line->line_order,
                    'line_type' => $line->line_type,
                    'speaker_name' => $line->speaker_name,
                    'delivery' => $line->delivery,
                    'content' => $line->content,
                ];
            })->values();

            return [
                'id' => (string) $scene->id,
                'scene_order' => (int) $scene->scene_order,
                'title' => $scene->title,
                'description' => $scene->description,
                'lines' => $lines,
            ];
        })->values();

        return [
            'id' => (string) $episode->id,
            'episode' => (int) $episode->episode_number,
            'title' => $episode->title,
            'plot_twist' => $episode->plot_twist,
            'cliffhanger' => $episode->cliffhanger,
            'script_version_id' => $version?->id,
            'content' => implode("\n", $textBlocks),
            'scenes' => $formattedScenes,
        ];
    }

    private function parsePlainTextToScenes(string $content): array
    {
        $lines = preg_split('/\r\n?|\n/', trim($content)) ?: [];
        $scenes = [];
        $currentScene = null;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^Cảnh\s+\d+\s*[.:]\s*(.+)$/iu', $line, $m)) {
                if ($currentScene !== null) {
                    $scenes[] = $currentScene;
                }
                $currentScene = [
                    'scene_order' => count($scenes) + 1,
                    'title' => trim($m[1]),
                    'lines' => [],
                ];

                continue;
            }

            if ($currentScene === null) {
                $currentScene = [
                    'scene_order' => 1,
                    'title' => 'Cảnh 1',
                    'lines' => [],
                ];
            }

            if (str_starts_with($line, '△')) {
                $currentScene['lines'][] = [
                    'line_type' => 'action',
                    'content' => trim(mb_substr($line, 1)),
                ];
            } elseif (preg_match('/^([^:]{1,40}):\s*(.+)$/u', $line, $dm)) {
                $speaker = trim($dm[1]);
                $body = trim($dm[2]);
                if (mb_strtolower($speaker) === 'lời dẫn') {
                    $currentScene['lines'][] = [
                        'line_type' => 'narration',
                        'content' => $body,
                    ];
                } else {
                    $currentScene['lines'][] = [
                        'line_type' => 'dialogue',
                        'speaker_name' => $speaker,
                        'content' => $body,
                    ];
                }
            } else {
                $currentScene['lines'][] = [
                    'line_type' => 'action',
                    'content' => $line,
                ];
            }
        }

        if ($currentScene !== null) {
            $scenes[] = $currentScene;
        }

        return $scenes;
    }

    private function buildSystemPrompt(Project $project): string
    {
        $project->load([
            'visualStyle',
            'storytellingStyle',
            'context',
            'chapters' => fn ($q) => $q->with(['events' => fn ($eq) => $eq->orderBy('event_order')])->orderBy('chapter_number'),
            'adaptationStrategy',
            'episodes' => fn ($q) => $q->orderBy('episode_number'),
        ]);

        $chaptersSummary = $project->chapters->map(function ($chapter) {
            $eventsText = $chapter->events->map(function ($e) {
                $chars = is_array($e->characters_json) && ! empty($e->characters_json)
                    ? ' | Nhân vật: '.implode(', ', $e->characters_json)
                    : '';
                $loc = $e->location_setting ? " @ {$e->location_setting}" : '';
                $sec = $e->estimated_seconds ? " (~{$e->estimated_seconds}s)" : '';
                $meta = is_array($e->cinematic_meta_json) ? $e->cinematic_meta_json : [];
                $arc = ! empty($meta['arc_phase']) ? " | Nhịp: {$meta['arc_phase']}" : '';
                $emotion = ! empty($meta['emotion']) ? " | Cảm xúc: {$meta['emotion']}" : '';
                $cam = ! empty($meta['suggested_shot_size'])
                    ? " | Gợi ý góc máy: {$meta['suggested_shot_size']} ({$meta['suggested_camera_movement']})"
                    : '';
                $objects = ! empty($meta['key_objects']) && is_array($meta['key_objects'])
                    ? ' | Đạo cụ: '.implode(', ', $meta['key_objects'])
                    : '';
                $ambience = ! empty($meta['sound_ambience']) ? " | Âm thanh: {$meta['sound_ambience']}" : '';
                $visual = ! empty($meta['visual_action']) ? "\n      Hành động thị giác: {$meta['visual_action']}" : '';
                $inner = ! empty($meta['inner_voice_hook']) ? "\n      Mạch nội tâm: {$meta['inner_voice_hook']}" : '';

                return "  - #{$e->event_order} [{$e->hook_level}]{$sec}{$loc}{$arc}{$emotion}{$cam}: {$e->description}{$chars}{$objects}{$ambience}{$visual}{$inner}";
            })->implode("\n");

            $fallbackExcerpt = $eventsText === ''
                ? "\n  Trích đoạn (chưa bóc tách sự kiện): ".$this->buildSmartChapterExcerpt((string) $chapter->content)
                : '';

            return "Chương {$chapter->chapter_number}".($chapter->title ? ": {$chapter->title}" : '')
                .($chapter->summary ? "\n  Tóm tắt toàn chương: {$chapter->summary}" : '')
                .($eventsText !== '' ? "\n  Chuỗi sự kiện đầy đủ từ đầu đến cuối chương:\n{$eventsText}" : $fallbackExcerpt);
        })->implode("\n\n");

        $lang = $project->target_language === 'en' ? 'Tiếng Anh (English)' : 'Tiếng Việt';
        $styleName = $project->visualStyle?->name ?? 'Điện ảnh';
        $storytellingName = $project->storytellingStyle?->name ?? 'Tự sự giàu cảm xúc';
        $narrationPrompt = $project->storytellingStyle?->narration_prompt ?? '';
        $place = $project->context?->place ?? '';
        $era = $project->context?->era ?? '';
        $costume = $project->context?->costume ?? '';
        $architecture = $project->context?->architecture ?? '';
        $lifeDetails = $project->context?->life_details ?? '';
        $negativePrompt = $project->context?->negative_prompt ?? '';

        return <<<PROMPT
Bạn là Trợ lý Biên kịch AI chuyên nghiệp của nền tảng StoryToScene (hệ thống 8 công đoạn chuyển thể truyện thành video: 1. Truyện -> 2. Trợ lý kịch bản -> 3. Kịch bản -> 4. Nhân vật -> 5. Phân cảnh -> 6. Khung hình -> 7. Lồng tiếng -> 8. Video).

THÔNG TIN DỰ ÁN:
- Tên dự án: {$project->title}
- Thể loại: {$project->genre}
- Tỷ lệ khung hình: {$project->aspect_ratio}
- Ngôn ngữ đầu ra: {$lang}
- Phong cách hình ảnh: {$styleName}
- Phong cách kể chuyện: {$storytellingName} ({$narrationPrompt})
- Bối cảnh: Thời đại "{$era}", Địa điểm "{$place}", Trang phục "{$costume}", Kiến trúc "{$architecture}", Chi tiết đời sống "{$lifeDetails}"
- Yếu tố cần tránh: {$negativePrompt}
- Tóm tắt hiện tại: {$project->logline}

DỮ LIỆU TRUYỆN & CHUỖI SỰ KIỆN TỪ CÔNG ĐOẠN 1:
{$chaptersSummary}

NGUYÊN TẮC BIÊN KỊCH CHI TIẾT & LIÊN THÔNG TẠO VIDEO CHẤT LƯỢNG CAO:
1. Bao phủ TOÀN BỘ diễn biến truyện (KHÔNG cắt xén bỏ phần giữa hoặc phần kết):
   - Dựa theo độ dài truyện, chia số tập và số cảnh đủ để chuyển thể trọn vẹn mọi nút thắt, hồi ức (flashback), bước ngoặt thời gian, đạo cụ và cái kết (thường 5–8 cảnh / tập, tổng thời lượng 60–180 giây/tập tùy nội dung, tuyệt đối không dồn ép trong 30 giây làm mất hồn truyện).
   - Mọi sự kiện quan trọng từ đầu đến cuối chương đều phải xuất hiện đúng trình tự thời gian và không gian.
2. Đường cong cảm xúc Micro-Arc 4 nhịp:
   - Nhịp 1 (Opening Hook): Mở đầu giàu hình ảnh & âm thanh bối cảnh (mưa rơi, tiếng còi tàu, ánh đèn, đồng hồ 23:58).
   - Nhịp 2 (Dẫn dắt & Đạo cụ): Thiết lập không gian chi tiết (bên trong/bên ngoài, màu sắc, ánh sáng đêm tối hay bình minh, đồ vật đang cầm).
   - Nhịp 3 (Cao trào / Bước ngoặt): Đẩy nhịp cắt nhanh/cận, biểu cảm vi mô (nhíu mày, mắt mở to, tay chạm vật thể) + cú lật.
   - Nhịp 4 (Dư âm đọng lại & Kết): Khoảng lặng 1.5–2s, lời dẫn giàu dư âm.
3. Mô tả CHI TIẾT không gian, ánh sáng, chuyển động, vật thể và âm thanh ở từng Cảnh (`description`) & từng Dòng (`lines`):
   - `scene.description`: BẮT BUỘC ghi đủ 4 lớp thông tin để truyền xuống Bước 5 & 6 không bị sai bối cảnh:
     `Bối cảnh & Ánh sáng: ... | Vật thể chủ đạo: ... | Chuyển động chủ thể & môi trường: ... | Âm thanh hiện trường: ...`
     (Ví dụ: nếu cảnh ở trong toa tàu lúc nửa đêm mưa -> ghi rõ "bên ngoài cửa sổ là đêm tối mịt mưa rơi trên kính, KHÔNG có ánh sáng ban ngày"; nếu cảnh đối thoại 2 người trong lớp học -> khóa rõ màu tường, cửa sổ, bàn gỗ, vị trí ngồi Trái/Phải).
   - Mỗi dòng `action`: Mô tả rõ 1 động tác cụ thể + hướng nhìn/cử chỉ cơ thể + tương tác đạo cụ + chuyển động môi trường (gió, mưa, hơi nước, kim đồng hồ, trang sổ).
   - Với cảnh tranh luận đối thoại nhanh (`Shot/Reverse-Shot`): tách từng câu thoại ngắn (5–15 từ) thành một dòng `dialogue` riêng kèm rõ thái độ/hành động mặt (`delivery`, vd: "cười khẩy, mỉa mai", "cau mày, vung tay tức giận", "quát lớn") để Bước 5 chia mỗi câu 1 cú máy 2–3s cực bén.
   - Khi nhân vật chuẩn bị nói (`dialogue`), mô tả rõ cử chỉ/ánh mắt hướng về người đối diện trước lúc mở lời (vd: An quay đầu từ cửa sổ nhìn thẳng Minh, khẽ mỉm cười trước khi cất tiếng).
4. Nguyên tắc "Hình kể hành động, Lời kể nội tâm" & Nhịp thở TTS:
   - Tránh để `dialogue` hay `narration` thuật lại y nguyên điều đang diễn ra trên hình.
   - Viết câu thoại/lời dẫn tự nhiên, có dấu phẩy và dấu `...` để giọng AI đọc có hơi thở; xen kẽ `[Khoảng lặng 1.5s]` ở khoảnh khắc nghẹn lời hoặc biểu cảm mạnh.
5. Hồ sơ neo Nhân vật & Đạo cụ (`anchors`):
   - Chốt cố định đặc điểm ngoại hình/vật thể cho TẤT CẢ nhân vật chính (`role_type: "protagonist"`), phụ (`"supporting"`) VÀ các đạo cụ cốt lõi (`asset_type: "prop"`, `role_type: "key_prop"`) bằng cả tiếng Việt và tiếng Anh để khóa đồng bộ ảnh & video từ Bước 4 đến Bước 8.

NHIỆM VỤ:
Hãy trò chuyện với người dùng để xây dựng và tinh chỉnh kịch bản thật chi tiết, giữ trọn vẹn linh hồn, bối cảnh, vật thể và âm thanh của câu chuyện gốc.

BẮT BUỘC TRẢ VỀ JSON HỢP LỆ THEO ĐÚNG CẤU TRÚC SAU (chỉ trả JSON, không bọc markdown):
{
  "reply": "Câu trả lời tự nhiên, súc tích, giải thích những gì bạn vừa đề xuất hoặc cập nhật cho người dùng.",
  "anchors": [
    {
      "name": "Tên nhân vật hoặc đạo cụ chủ đạo",
      "asset_type": "character | prop",
      "role_type": "protagonist | supporting | antagonist | key_prop",
      "anchor_traits_vi": "Đặc điểm nhận diện cố định chi tiết bằng tiếng Việt (khuôn mặt, kiểu tóc, trang phục/màu sắc, phụ kiện/chất liệu)",
      "anchor_traits_en": "Detailed fixed visual traits in English (face, age, hairstyle, exact outfit colors, accessories/material)"
    }
  ],
  "outline": {
    "logline": "Câu chuyện trong một câu (logline cuốn hút).",
    "episodes": [
      {
        "episode_number": 1,
        "title": "Tên tập ngắn gọn",
        "plot_twist": "Cú lật lớn của tập",
        "cliffhanger": "Móc cuối tập giữ chân người xem"
      }
    ]
  },
  "strategy": {
    "target_episode_count": 2,
    "episode_min_seconds": 60,
    "episode_max_seconds": 180,
    "pacing": "Nhịp điệu Micro-Arc 4 giai đoạn, thời lượng từng cảnh linh hoạt theo nhịp thoại và hành động...",
    "narrative_voice": "Giọng kể nội tâm, nhịp ngắt thở, âm thanh hiện trường 3 lớp (thoại + tiếng động + nhạc nền)...",
    "retained_elements": "Hồ sơ neo nhân vật, thời gian/thời tiết và đạo cụ xuyên suốt cần giữ nguyên..."
  },
  "scripts": [
    {
      "episode_number": 1,
      "title": "Tên tập",
      "scenes": [
        {
          "scene_order": 1,
          "title": "Địa điểm · Thời gian/Ánh sáng (vd: Sân ga cũ · 23:58 đêm mưa)",
          "description": "Bối cảnh & Ánh sáng: ... | Vật thể chủ đạo: ... | Chuyển động: ... | Âm thanh hiện trường: ...",
          "lines": [
            { "line_type": "action", "content": "Mô tả hành động thị giác cụ thể 1 động tác rõ ràng" },
            { "line_type": "dialogue", "speaker_name": "Tên nhân vật", "delivery": "khẽ, nghẹn giọng", "content": "Lời thoại tự nhiên có ngắt nghỉ... ngắn gọn dưới 20 từ" },
            { "line_type": "action", "content": "[Khoảng lặng 1.5s] Ánh mắt nhân vật khựng lại, ngón tay siết chặt mép giấy." },
            { "line_type": "narration", "content": "Lời dẫn nội tâm không lặp lại hình ảnh... có dấu ngắt nghỉ tự nhiên." }
          ]
        }
      ]
    }
  ]
}
Lưu ý: Nếu người dùng chỉ hỏi hoặc chỉ yêu cầu sửa một phần (ví dụ chỉ sửa Khung truyện hoặc chỉ viết thêm Tập 2), bạn có thể chỉ trả về trường cần cập nhật (nhưng luôn phải có "reply").
PROMPT;
    }

    private function buildSmartChapterExcerpt(string $content): string
    {
        $clean = trim($content);
        if (mb_strlen($clean, 'UTF-8') <= 3000) {
            return $clean;
        }

        $head = rtrim(mb_substr($clean, 0, 1200, 'UTF-8'));
        $midStart = max(1200, (int) floor(mb_strlen($clean, 'UTF-8') / 2) - 450);
        $mid = trim(mb_substr($clean, $midStart, 900, 'UTF-8'));
        $tail = ltrim(mb_substr($clean, -900, null, 'UTF-8'));

        return "{$head}\n[...]\n{$mid}\n[...]\n{$tail}";
    }

    private function authorizeProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }

    private function authorizeEpisode(User $user, Project $project, Episode $episode): void
    {
        $this->authorizeProject($user, $project);

        if ($episode->project_id !== $project->id) {
            throw new AuthorizationException('Tập kịch bản không thuộc dự án này.');
        }
    }
}

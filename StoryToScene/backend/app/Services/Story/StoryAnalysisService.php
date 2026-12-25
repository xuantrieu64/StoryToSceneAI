<?php

namespace App\Services\Story;

use App\Models\AiModel;
use App\Models\Chapter;
use App\Models\Project;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\PromptTemplateService;
use App\Services\Ai\ProviderGuardService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoryAnalysisService
{
    private const STOP_WORDS = [
        'Chương', 'Hồi', 'Nhưng', 'Tuy', 'Sau', 'Khi', 'Nếu', 'Một', 'Hai', 'Ba',
        'Trong', 'Ngoài', 'Trên', 'Dưới', 'Ngày', 'Đêm', 'Sáng', 'Chiều', 'Tối',
        'Người', 'Hắn', 'Nàng', 'Anh', 'Cô', 'Ông', 'Bà', 'Cậu', 'Em', 'Chị',
        'Thế', 'Rồi', 'Cũng', 'Và', 'Hoặc', 'Vì', 'Bởi', 'Nên', 'Tại', 'Với',
        'Không', 'Chẳng', 'Chưa', 'Đã', 'Đang', 'Sẽ', 'Phải', 'Còn', 'Lại',
        'Tất', 'Mọi', 'Ai', 'Gì', 'Đâu', 'Nào', 'Sao', 'Thật', 'Quá', 'Rất',
        'Vừa', 'Mới', 'Chỉ', 'Cả', 'Ngay', 'Lúc', 'Chợt', 'Đột', 'Bỗng',
        'The', 'And', 'But', 'Then', 'When', 'After', 'Before', 'While', 'She', 'He', 'They',
    ];

    public function __construct(
        private StoryService $storyService,
        private ?GeminiService $geminiService = null,
        private ?AiQuotaService $aiQuotaService = null,
        private ?PromptTemplateService $promptTemplateService = null,
        private ?ProviderGuardService $providerGuard = null,
    ) {}

    /**
     * Phân tích sự kiện cho các chương được chọn (hoặc toàn bộ chương của dự án).
     * Ưu tiên dùng Gemini AI theo mẫu `story_event_analysis` (trừ 1 lượt AI Chat/chương);
     * tự động dùng bộ tách heuristic khi chưa cấu hình GEMINI_API_KEY.
     */
    public function analyzeChapters(User $user, Project $project, array $chapterIds = []): Collection
    {
        $this->storyService->authorizeProject($user, $project);
        $project->loadMissing(['visualStyle', 'storytellingStyle', 'context']);

        $query = $project->chapters()->orderBy('chapter_number');
        if (! empty($chapterIds)) {
            $query->whereIn('id', $chapterIds);
        }

        $chapters = $query->get();

        if ($chapters->isEmpty()) {
            throw ValidationException::withMessages([
                'chapters' => ['Dự án chưa có chương nào để phân tích sự kiện.'],
            ]);
        }

        $defaultPlace = $project->context?->place ?: 'Không gian truyện';
        $gemini = $this->geminiService ?? app(GeminiService::class);
        $quota = $this->aiQuotaService ?? app(AiQuotaService::class);
        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $useGemini = $gemini->isConfigured();
        $chatModel = null;

        if ($useGemini) {
            $chatModel = $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');
        } else {
            $guard->ensureSystemEnabled();
        }

        $analyzedCount = 0;
        $totalEvents = 0;

        foreach ($chapters as $chapter) {
            $content = trim($this->storyService->normalizeText((string) $chapter->content));
            $usedAiForChapter = false;

            if ($useGemini && $content !== '') {
                $analysis = Cache::lock("ai_chat:user:{$user->id}", 30)->block(10, function () use (
                    $user,
                    $project,
                    $chapter,
                    $content,
                    $defaultPlace,
                    $gemini,
                    $quota,
                    $guard,
                    $chatModel,
                    &$usedAiForChapter
                ): array {
                    $quota->ensureCanChat($user);
                    try {
                        $aiAnalysis = $this->analyzeChapterWithGemini($project, $chapter, $content, $defaultPlace, $gemini, $chatModel?->model_code);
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
                    if ($aiAnalysis !== null) {
                        $usedAiForChapter = true;

                        return $aiAnalysis;
                    }

                    return $this->analyzeSingleChapter($chapter, $defaultPlace);
                });
            } else {
                $analysis = $this->analyzeSingleChapter($chapter, $defaultPlace);
            }

            DB::transaction(function () use ($user, $project, $chapter, $analysis, $usedAiForChapter, $quota) {
                $chapter->events()->delete();

                foreach ($analysis['events'] as $eventData) {
                    $chapter->events()->create($eventData);
                }

                $chapter->update([
                    'summary' => $analysis['summary'],
                    'events_analyzed_at' => now(),
                ]);

                if ($usedAiForChapter) {
                    $quota->consumeChatTurn($user, $project->id, [
                        'feature' => 'story_event_analysis',
                        'chapter_id' => $chapter->id,
                        'chapter_number' => $chapter->chapter_number,
                        'model' => $chatModel?->model_code ?? config('services.gemini.model'),
                    ]);
                }
            });

            $analyzedCount++;
            $totalEvents += count($analysis['events']);
        }

        DB::table('activity_logs')->insert([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'action' => 'ANALYZE_STORY_EVENTS',
            'entity_name' => 'chapters',
            'entity_id' => (string) $project->id,
            'meta_json' => json_encode([
                'analyzed_chapters' => $analyzedCount,
                'total_events' => $totalEvents,
                'mode' => $useGemini ? 'gemini_cinematic' : 'heuristic',
            ]),
            'created_at' => now(),
        ]);

        return $project->chapters()
            ->withCount('events')
            ->orderBy('chapter_number')
            ->get();
    }

    /**
     * Dùng Gemini AI + PromptTemplate `story_event_analysis` bóc tách sự kiện điện ảnh giàu hình ảnh & gợi ý góc máy.
     *
     * @return array{summary: string, events: array<int, array<string, mixed>>}|null
     */
    private function analyzeChapterWithGemini(
        Project $project,
        Chapter $chapter,
        string $content,
        string $defaultPlace,
        GeminiService $gemini,
        ?string $modelCode = null
    ): ?array {
        $templateService = $this->promptTemplateService ?? app(PromptTemplateService::class);
        $template = $templateService->getActive(PromptTemplateService::CODE_STORY_EVENT_ANALYSIS);

        $excerpt = mb_strlen($content, 'UTF-8') > 16000
            ? mb_substr($content, 0, 16000, 'UTF-8')."\n[...]"
            : $content;

        $rendered = $templateService->render(PromptTemplateService::CODE_STORY_EVENT_ANALYSIS, [
            'project_title' => $project->title,
            'genre' => $project->genre ?: 'Tâm lý / Kịch tính',
            'visual_style' => $project->visualStyle?->name ?? 'Điện ảnh',
            'storytelling_style' => $project->storytellingStyle?->name ?? 'Tự sự giàu cảm xúc',
            'default_place' => $defaultPlace,
            'era' => $project->context?->era ?? '',
            'costume' => $project->context?->costume ?? '',
            'chapter_number' => (string) $chapter->chapter_number,
            'chapter_title' => $chapter->title ?: "Chương {$chapter->chapter_number}",
            'chapter_content' => $excerpt,
        ]);

        $payload = $gemini->generateStructuredScriptResponse($template['system_prompt'], [
            ['role' => 'user', 'text' => $rendered['prompt']],
        ], $modelCode);

        $rawEvents = $payload['events'] ?? null;
        if (! is_array($rawEvents) || empty($rawEvents)) {
            return null;
        }

        $events = [];
        $order = 1;
        foreach ($rawEvents as $item) {
            if (! is_array($item)) {
                continue;
            }
            $description = trim((string) ($item['description'] ?? ''));
            $visualAction = trim((string) ($item['visual_action'] ?? ''));
            if ($description === '' && $visualAction === '') {
                continue;
            }
            if ($description === '') {
                $description = $visualAction;
            }

            $hookLevel = strtolower(trim((string) ($item['hook_level'] ?? 'medium')));
            if (! in_array($hookLevel, ['high', 'medium', 'low'], true)) {
                $hookLevel = 'medium';
            }

            $pacing = strtolower(trim((string) ($item['pacing'] ?? 'medium')));
            if (! in_array($pacing, ['fast', 'medium', 'slow'], true)) {
                $pacing = 'medium';
            }

            $arcPhase = strtolower(trim((string) ($item['arc_phase'] ?? '')));
            if (! in_array($arcPhase, ['opening_hook', 'context_setup', 'climax_turn', 'lingering_echo'], true)) {
                $arcPhase = $order === 1 ? 'opening_hook' : ($hookLevel === 'high' ? 'climax_turn' : 'context_setup');
            }

            $characters = is_array($item['characters'] ?? null)
                ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $item['characters'])))
                : [];
            $keyObjects = is_array($item['key_objects'] ?? null)
                ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $item['key_objects'])))
                : [];
            $tags = is_array($item['tags'] ?? null)
                ? array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $item['tags']))))
                : ['điện ảnh'];

            $hookNote = trim((string) ($item['hook_note'] ?? ''));
            $estimatedSeconds = is_numeric($item['estimated_seconds'] ?? null)
                ? max(2, min(15, (int) $item['estimated_seconds']))
                : 4;

            $events[] = [
                'event_order' => $order++,
                'description' => $description,
                'location_setting' => mb_substr(trim((string) ($item['location_setting'] ?? '')) ?: $defaultPlace, 0, 255),
                'characters_json' => array_slice($characters, 0, 8),
                'hook_level' => $hookLevel,
                'hook_note' => $hookNote !== '' ? mb_substr($hookNote, 0, 255) : null,
                'pacing' => $pacing,
                'estimated_seconds' => $estimatedSeconds,
                'tags_json' => $tags,
                'cinematic_meta_json' => [
                    'arc_phase' => $arcPhase,
                    'emotion' => trim((string) ($item['emotion'] ?? '')),
                    'visual_action' => $visualAction !== '' ? $visualAction : $description,
                    'inner_voice_hook' => trim((string) ($item['inner_voice_hook'] ?? '')),
                    'suggested_shot_size' => trim((string) ($item['suggested_shot_size'] ?? 'Trung cảnh')),
                    'suggested_camera_movement' => trim((string) ($item['suggested_camera_movement'] ?? 'Đứng yên')),
                    'sound_ambience' => trim((string) ($item['sound_ambience'] ?? '')),
                    'key_objects' => array_slice($keyObjects, 0, 6),
                ],
            ];
        }

        if (empty($events)) {
            return null;
        }

        $summary = trim((string) ($payload['summary'] ?? ''));
        if ($summary === '') {
            $summary = $this->buildChapterSummary($events, $chapter);
        }

        return [
            'summary' => mb_substr($summary, 0, 1000),
            'events' => $events,
        ];
    }

    /**
     * Phân tích một chương thành tóm tắt và danh sách sự kiện có cấu trúc (heuristic fallback).
     */
    private function analyzeSingleChapter(Chapter $chapter, string $defaultPlace): array
    {
        $content = trim($this->storyService->normalizeText($chapter->content));
        if ($content === '') {
            return [
                'summary' => $chapter->title ?: "Chương {$chapter->chapter_number} chưa có nội dung.",
                'events' => [
                    [
                        'event_order' => 1,
                        'description' => $chapter->title ?: "Mở đầu chương {$chapter->chapter_number}",
                        'location_setting' => $defaultPlace,
                        'characters_json' => [],
                        'hook_level' => 'low',
                        'hook_note' => null,
                        'pacing' => 'medium',
                        'estimated_seconds' => 4,
                        'tags_json' => ['mở đầu'],
                        'cinematic_meta_json' => [
                            'arc_phase' => 'opening_hook',
                            'emotion' => 'tò mò',
                            'visual_action' => $chapter->title ?: "Mở đầu chương {$chapter->chapter_number}",
                            'inner_voice_hook' => '',
                            'suggested_shot_size' => 'Toàn cảnh',
                            'suggested_camera_movement' => 'Kéo ra',
                            'sound_ambience' => '',
                            'key_objects' => [],
                        ],
                    ],
                ],
            ];
        }

        $segments = $this->segmentIntoBeats($content);
        $events = [];
        $totalSegments = count($segments);

        foreach ($segments as $index => $segment) {
            $order = $index + 1;
            $wordCount = $this->storyService->countWords($segment);
            $characters = $this->extractCharacters($segment);
            $location = $this->extractLocation($segment, $defaultPlace);
            $hook = $this->detectHook($segment, $order === $totalSegments);
            $pacing = $this->detectPacing($segment, $wordCount);
            $tags = $this->detectTags($segment, $hook['level'], $order, $totalSegments);
            $description = $this->buildDescription($segment);
            $arcPhase = match (true) {
                $order === 1 => 'opening_hook',
                $order === $totalSegments && $totalSegments > 1 => 'lingering_echo',
                $hook['level'] === 'high' => 'climax_turn',
                default => 'context_setup',
            };
            [$shotSize, $cameraMove] = $this->suggestCameraForFallback($arcPhase, $pacing);
            $keyObjects = $this->extractKeyObjects($segment);
            $soundAmbience = $this->extractSoundAmbience($segment);
            $estimatedSeconds = $pacing === 'fast'
                ? max(3, min(6, (int) round($wordCount / 22)))
                : max(4, min(8, (int) round($wordCount / 18)));

            $events[] = [
                'event_order' => $order,
                'description' => $description,
                'location_setting' => $location,
                'characters_json' => $characters,
                'hook_level' => $hook['level'],
                'hook_note' => $hook['note'],
                'pacing' => $pacing,
                'estimated_seconds' => $estimatedSeconds,
                'tags_json' => $tags,
                'cinematic_meta_json' => [
                    'arc_phase' => $arcPhase,
                    'emotion' => $hook['level'] === 'high' ? 'căng thẳng' : 'tự sự',
                    'visual_action' => $description,
                    'inner_voice_hook' => '',
                    'suggested_shot_size' => $shotSize,
                    'suggested_camera_movement' => $cameraMove,
                    'sound_ambience' => $soundAmbience,
                    'key_objects' => $keyObjects,
                ],
            ];
        }

        $summary = $this->buildChapterSummary($events, $chapter);

        return [
            'summary' => $summary,
            'events' => $events,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function suggestCameraForFallback(string $arcPhase, string $pacing): array
    {
        if ($arcPhase === 'opening_hook') {
            return ['Toàn cảnh', 'Nâng máy chậm'];
        }
        if ($arcPhase === 'climax_turn' || $pacing === 'fast') {
            return ['Trung cận động', 'Bám theo nhanh'];
        }
        if ($arcPhase === 'lingering_echo') {
            return ['Cận cảnh', 'Đẩy chậm vào'];
        }

        return ['Trung cảnh', 'Lia máy'];
    }

    /**
     * Gom các đoạn văn bản thành các nhịp sự kiện hợp lý (khoảng 90-220 từ mỗi sự kiện).
     *
     * @return array<int, string>
     */
    private function segmentIntoBeats(string $content): array
    {
        $paragraphs = array_values(array_filter(
            array_map('trim', preg_split('/\n+/u', $content) ?: []),
            fn (string $p) => $p !== ''
        ));

        if (empty($paragraphs)) {
            return [$content];
        }

        $beats = [];
        $buffer = [];
        $bufferWords = 0;

        foreach ($paragraphs as $paragraph) {
            $pWords = $this->storyService->countWords($paragraph);
            $buffer[] = $paragraph;
            $bufferWords += $pWords;

            $hasSceneShift = (bool) preg_match('/^(sáng|chiều|tối|đêm|hôm sau|ngày hôm sau|lát sau|vài phút sau|tại |trong khi đó|ở một nơi khác)/iu', $paragraph);

            if ($bufferWords >= 120 || ($hasSceneShift && $bufferWords >= 60)) {
                $beats[] = implode("\n", $buffer);
                $buffer = [];
                $bufferWords = 0;
            }
        }

        if (! empty($buffer)) {
            if (! empty($beats) && $bufferWords < 35) {
                $beats[count($beats) - 1] .= "\n".implode("\n", $buffer);
            } else {
                $beats[] = implode("\n", $buffer);
            }
        }

        return $beats;
    }

    private function buildDescription(string $segment): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($segment)) ?? trim($segment);
        if (mb_strlen($clean) <= 240) {
            return $clean;
        }

        $sentences = preg_split('/(?<=[.!?…])\s+/u', $clean) ?: [$clean];
        $result = '';

        foreach ($sentences as $sentence) {
            $candidate = $result === '' ? $sentence : $result.' '.$sentence;
            if (mb_strlen($candidate) > 240 && $result !== '') {
                break;
            }
            $result = $candidate;
        }

        if (mb_strlen($result) > 260) {
            return rtrim(mb_substr($result, 0, 237)).'...';
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function extractCharacters(string $segment): array
    {
        $found = [];

        // 1. Tên nhân vật trước dấu hai chấm (lời thoại dạng kịch bản/truyện)
        if (preg_match_all('/(?:^|\n)\s*([\p{Lu}][\p{L}\s]{1,25}?)\s*:/mu', $segment, $speakerMatches)) {
            foreach ($speakerMatches[1] as $name) {
                $name = trim($name);
                if (! in_array($name, self::STOP_WORDS, true)) {
                    $found[$name] = true;
                }
            }
        }

        // 2. Tên riêng 2-3 từ viết hoa chữ cái đầu (ví dụ: Minh Anh, Lâm Phong)
        if (preg_match_all('/\b(\p{Lu}\p{Ll}+(?:\s+\p{Lu}\p{Ll}+){1,2})\b/u', $segment, $nameMatches)) {
            foreach ($nameMatches[1] as $name) {
                $firstWord = explode(' ', $name)[0];
                if (! in_array($firstWord, self::STOP_WORDS, true)) {
                    $found[$name] = true;
                }
            }
        }

        return array_slice(array_keys($found), 0, 6);
    }

    private function extractLocation(string $segment, string $defaultPlace): string
    {
        $pattern = '/\b(?:tại|trong|trên|dưới|ngoài|ở)\s+(phòng[^,.;\n]{2,35}|rừng[^,.;\n]{2,35}|nhà[^,.;\n]{2,35}|quán[^,.;\n]{2,35}|sân[^,.;\n]{2,35}|cung[^,.;\n]{2,35}|điện[^,.;\n]{2,35}|đường[^,.;\n]{2,35}|bệnh viện[^,.;\n]{0,25}|trường[^,.;\n]{2,35}|văn phòng[^,.;\n]{0,25})/iu';

        if (preg_match($pattern, $segment, $match)) {
            return mb_substr(trim($match[1]), 0, 120);
        }

        return $defaultPlace;
    }

    /**
     * @return array{level: string, note: ?string}
     */
    private function detectHook(string $segment, bool $isLastEvent): array
    {
        $highKeywords = '/\b(bất ngờ|đột nhiên|kinh hoàng|bí mật|sự thật|phản bội|chết|máu|tiếng hét|bật khóc|sững sờ|vỡ òa|nổ tung|âm mưu)\b/iu';
        $mediumKeywords = '/\b(nhưng|tuy nhiên|bỗng|lặng lẽ|ánh mắt|nghi ngờ|câu hỏi|quay lại|bí ẩn|căng thẳng)\b/iu';

        if (preg_match($highKeywords, $segment) || ($isLastEvent && str_contains($segment, '?'))) {
            return [
                'level' => 'high',
                'note' => $isLastEvent ? 'Điểm nhấn / mở nút thắt cuối chương' : 'Cao trào hoặc bước ngoặt cảm xúc',
            ];
        }

        if (preg_match($mediumKeywords, $segment) || str_contains($segment, '!') || $isLastEvent) {
            return [
                'level' => 'medium',
                'note' => $isLastEvent ? 'Chuyển tiếp sang chương kế tiếp' : 'Tình tiết dẫn dắt mạch truyện',
            ];
        }

        return [
            'level' => 'low',
            'note' => null,
        ];
    }

    private function detectPacing(string $segment, int $wordCount): string
    {
        $hasDialogue = str_contains($segment, '"') || str_contains($segment, '“') || str_contains($segment, '—') || str_contains($segment, ':');
        $actionCues = preg_match_all('/\b(chạy|lao|đánh|hét|giật|rút|đẩy|ngã|vội|lập tức|nhanh chóng)\b/iu', $segment);

        if ($actionCues >= 2 || ($hasDialogue && $wordCount < 110)) {
            return 'fast';
        }

        if (! $hasDialogue && $wordCount >= 140) {
            return 'slow';
        }

        return 'medium';
    }

    /**
     * @return array<int, string>
     */
    private function detectTags(string $segment, string $hookLevel, int $order, int $total): array
    {
        $tags = [];

        if ($order === 1) {
            $tags[] = 'mở đầu';
        }
        if ($order === $total && $total > 1) {
            $tags[] = 'kết chương';
        }
        if (str_contains($segment, '"') || str_contains($segment, '“') || preg_match('/(?:^|\n)\s*[-—]/u', $segment)) {
            $tags[] = 'hội thoại';
        }
        if ($hookLevel === 'high') {
            $tags[] = 'cao trào';
        }
        if (preg_match('/\b(chạy|lao|đánh|hét|bước|quay|nhìn)\b/iu', $segment)) {
            $tags[] = 'hành động';
        }
        if (empty($tags)) {
            $tags[] = 'tự sự';
        }

        return array_values(array_unique($tags));
    }

    private function buildChapterSummary(array $events, Chapter $chapter): string
    {
        if (empty($events)) {
            return $chapter->title ?: "Chương {$chapter->chapter_number}";
        }

        $first = $events[0]['description'];
        $highEvent = collect($events)->firstWhere('hook_level', 'high');
        $last = $events[count($events) - 1]['description'];

        $highlight = $highEvent ? $highEvent['description'] : $last;
        if ($highlight === $first || count($events) === 1) {
            return mb_substr($first, 0, 320);
        }

        $combined = mb_substr($first, 0, 150).' ... '.mb_substr($highlight, 0, 150);

        return mb_substr($combined, 0, 320);
    }

    /**
     * @return array<int, string>
     */
    private function extractKeyObjects(string $segment): array
    {
        $patterns = [
            'tấm vé tàu cũ' => '/tấm\s+vé\s+tàu(?:\s+cũ)?|vé\s+tàu/iu',
            'đồng hồ đeo tay' => '/đồng\s+hồ(?:\s+đeo\s+tay)?/iu',
            'đoàn tàu cũ' => '/đoàn\s+tàu(?:\s+cũ)?|toa\s+tàu/iu',
            'cuốn sổ nhỏ' => '/cuốn\s+sổ(?:\s+nhỏ)?/iu',
            'khăn quàng đỏ' => '/khăn(?:\s+choàng|\s+quàng)?\s+đỏ(?:\s+sẫm)?/iu',
            'điện thoại' => '/điện\s+thoại/iu',
            'túi xách đen' => '/túi(?:\s+xách)?(?:\s+màu)?\s+đen/iu',
            'phong thư' => '/phong\s+thư|lá\s+thư/iu',
        ];

        $objects = [];
        foreach ($patterns as $label => $regex) {
            if (preg_match($regex, $segment)) {
                $objects[] = $label;
            }
        }

        return array_slice($objects, 0, 6);
    }

    private function extractSoundAmbience(string $segment): string
    {
        $sounds = [];
        if (preg_match('/mưa|rả\s+rích/iu', $segment)) {
            $sounds[] = 'tiếng mưa rơi rả rích trên mái hiên và mặt kính';
        }
        if (preg_match('/gió/iu', $segment)) {
            $sounds[] = 'tiếng gió đêm thổi qua đường ray';
        }
        if (preg_match('/còi\s+tàu/iu', $segment)) {
            $sounds[] = 'tiếng còi tàu vang vọng từ xa';
        }
        if (preg_match('/phanh|đoàn\s+tàu|chuyển\s+bánh|động\s+cơ/iu', $segment)) {
            $sounds[] = 'tiếng động cơ tàu hỏa và bánh sắt lăn trên ray';
        }
        if (preg_match('/tích\s+tắc|đồng\s+hồ/iu', $segment)) {
            $sounds[] = 'tiếng kim đồng hồ tích tắc đều đặn';
        }
        if (preg_match('/bước\s+chân|chạy/iu', $segment)) {
            $sounds[] = 'tiếng bước chân trên nền sân ga ướt';
        }

        return implode(', ', array_slice($sounds, 0, 3));
    }
}

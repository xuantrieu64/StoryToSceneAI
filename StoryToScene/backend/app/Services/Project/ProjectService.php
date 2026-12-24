<?php

namespace App\Services\Project;

use App\Exceptions\QuotaExceededException;
use App\Models\AiMessage;
use App\Models\AiModel;
use App\Models\FinalVideoRender;
use App\Models\Project;
use App\Models\ProjectContext;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\ProviderGuardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProjectService
{
    public function __construct(
        private GeminiService $gemini,
        private AiQuotaService $aiQuotaService,
        private ?ProviderGuardService $providerGuard = null,
    ) {}

    public function getProjectQuota(User $user): array
    {
        $plan = $user->currentPlan();
        $maxActiveProjects = $plan?->max_active_projects !== null
            ? (int) $plan->max_active_projects
            : 1;

        $usedActiveProjects = Project::where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['archived'])
            ->count();

        return [
            'plan_code' => $plan?->code ?? 'free',
            'plan_name' => $plan?->name ?? 'Miễn phí',
            'max_active_projects' => $maxActiveProjects,
            'used_active_projects' => $usedActiveProjects,
            'remaining_active_projects' => max(0, $maxActiveProjects - $usedActiveProjects),
        ];
    }

    public function createProject(User $user, array $data): Project
    {
        return Cache::lock("create_project:user:{$user->id}", 10)->block(5, function () use ($user, $data) {
            // 1. Kiểm tra hạn mức (max_active_projects) dựa trên gói hiện tại
            $quota = $this->getProjectQuota($user);

            if ($quota['used_active_projects'] >= $quota['max_active_projects']) {
                throw new QuotaExceededException(
                    "Gói {$quota['plan_name']} tạo tối đa {$quota['max_active_projects']} dự án. Vui lòng xóa bớt hoặc nâng gói để tạo thêm."
                );
            }

            // 2. Transaction tạo dự án và bối cảnh
            return DB::transaction(function () use ($user, $data) {
                $project = Project::create([
                    'user_id' => $user->id,
                    'project_type' => $data['project_type'],
                    'title' => $data['title'],
                    'genre' => $data['genre'],
                    'visual_style_id' => $data['visual_style_id'],
                    'storytelling_style_id' => $data['storytelling_style_id'],
                    'target_language' => $data['target_language'],
                    'aspect_ratio' => $data['aspect_ratio'],
                    'summary' => $data['summary'] ?? null,
                    'status' => 'draft',
                ]);

                if (! empty($data['context'])) {
                    $project->projectContext()->create([
                        'era' => $data['context']['era'] ?? null,
                        'people' => $data['context']['people'] ?? null,
                        'place' => $data['context']['place'] ?? null,
                        'costume' => $data['context']['costume'] ?? null,
                        'architecture' => $data['context']['architecture'] ?? null,
                        'signage_text' => $data['context']['signage_text'] ?? null,
                        'life_details' => $data['context']['life_details'] ?? null,
                        'negative_prompt' => $data['context']['negative_prompt'] ?? null,
                        'source' => 'manual', // Hoặc 'ai' nếu có cờ từ client
                    ]);
                }

                // Ghi log (sử dụng bảng activity_logs)
                DB::table('activity_logs')->insert([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'action' => 'CREATE_PROJECT',
                    'entity_name' => 'projects',
                    'entity_id' => (string) $project->id,
                    'created_at' => now(),
                ]);

                return $project;
            });
        });
    }

    public function getProject(User $user, Project $project): Project
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }

        $project
            ->load(['visualStyle', 'storytellingStyle', 'context'])
            ->loadCount([
                'chapters',
                'episodes',
                'assets' => fn ($q) => $q->where('asset_type', 'character'),
            ]);
        $project->storyboards_count = $project->episodes()->whereHas('storyboard')->count();
        $this->attachPipelineMetrics($project);

        return $project;
    }

    private function attachPipelineMetrics(Project $project): void
    {
        $hasScriptAssistant = ($project->episodes_count ?? 0) > 0
            || filled($project->logline)
            || $project->adaptationStrategy()->exists()
            || AiMessage::query()
                ->whereHas('conversation', fn ($q) => $q->where('project_id', $project->id)->where('assistant_type', 'script_assistant'))
                ->exists();

        $shotStats = DB::table('shots')
            ->join('storyboards', 'storyboards.id', '=', 'shots.storyboard_id')
            ->join('episodes', 'episodes.id', '=', 'storyboards.episode_id')
            ->where('episodes.project_id', $project->id)
            ->selectRaw('COUNT(*) as total_shots')
            ->selectRaw('SUM(CASE WHEN shots.active_image_variant_id IS NOT NULL THEN 1 ELSE 0 END) as frames_ready')
            ->selectRaw("SUM(CASE WHEN shots.dialogue_text IS NOT NULL AND TRIM(shots.dialogue_text) <> '' THEN 1 ELSE 0 END) as voice_lines")
            ->selectRaw("SUM(CASE WHEN shots.dialogue_text IS NOT NULL AND TRIM(shots.dialogue_text) <> '' AND shots.active_audio_id IS NOT NULL THEN 1 ELSE 0 END) as voices_ready")
            ->selectRaw('SUM(CASE WHEN shots.active_video_variant_id IS NOT NULL THEN 1 ELSE 0 END) as videos_ready')
            ->first();

        $finalExportsCount = FinalVideoRender::query()
            ->join('storyboards', 'storyboards.id', '=', 'final_video_renders.storyboard_id')
            ->join('episodes', 'episodes.id', '=', 'storyboards.episode_id')
            ->where('episodes.project_id', $project->id)
            ->where('final_video_renders.render_status', 'COMPLETED')
            ->count();

        $project->script_assistant_started = $hasScriptAssistant;
        $project->total_shots_count = (int) ($shotStats->total_shots ?? 0);
        $project->frames_ready_count = (int) ($shotStats->frames_ready ?? 0);
        $project->voice_lines_count = (int) ($shotStats->voice_lines ?? 0);
        $project->voices_ready_count = (int) ($shotStats->voices_ready ?? 0);
        $project->videos_ready_count = (int) ($shotStats->videos_ready ?? 0);
        $project->final_exports_count = $finalExportsCount;
    }

    public function listProjects(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Project::query()
            ->where('user_id', $user->id)
            ->with(['visualStyle', 'storytellingStyle', 'context'])
            ->withCount([
                'chapters',
                'episodes',
                'assets' => fn ($q) => $q->where('asset_type', 'character'),
                'episodes as storyboards_count' => fn ($q) => $q->whereHas('storyboard'),
            ])
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        } else {
            $query->whereNotIn('status', ['archived']);
        }

        if (! empty($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $perPage = max(1, min($perPage, 100)); // chặn 1..100

        return $query->paginate($perPage);
    }

    public function updateProject(User $user, Project $project, array $data): Project
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền sửa dự án này.');
        }

        return DB::transaction(function () use ($user, $project, $data) {
            $projectFields = array_intersect_key($data, array_flip([
                'project_type', 'title', 'genre', 'visual_style_id', 'storytelling_style_id',
                'target_language', 'aspect_ratio', 'summary',
            ]));

            if (! empty($projectFields)) {
                $project->update($projectFields);
            }

            if (array_key_exists('context', $data) && is_array($data['context'])) {
                $contextFields = array_filter([
                    'era' => $data['context']['era'] ?? null,
                    'people' => $data['context']['people'] ?? null,
                    'place' => $data['context']['place'] ?? null,
                    'costume' => $data['context']['costume'] ?? null,
                    'architecture' => $data['context']['architecture'] ?? null,
                    'signage_text' => $data['context']['signage_text'] ?? null,
                    'life_details' => $data['context']['life_details'] ?? null,
                    'negative_prompt' => $data['context']['negative_prompt'] ?? null,
                ], fn ($v) => ! is_null($v));

                if (! empty($contextFields)) {
                    $project->context()->updateOrCreate(
                        ['project_id' => $project->id],
                        $contextFields
                    );
                }
            }

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'UPDATE_PROJECT',
                'entity_name' => 'projects',
                'entity_id' => (string) $project->id,
                'meta_json' => json_encode(['changed_fields' => array_keys($data)]),
                'created_at' => now(),
            ]);

            $fresh = $project->fresh(['visualStyle', 'storytellingStyle', 'context']);
            $fresh?->loadCount(['chapters', 'episodes']);

            return $fresh;
        });
    }

    public function deleteProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền xóa dự án này.');
        }

        DB::transaction(function () use ($user, $project) {
            $project->update(['status' => 'archived']);
            $project->delete(); // SoftDeletes → set deleted_at

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'DELETE_PROJECT',
                'entity_name' => 'projects',
                'entity_id' => (string) $project->id,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Dùng Gemini phân tích nội dung truyện / sự kiện đã nhập để đề xuất 8 trường bối cảnh (trừ 1 lượt AI chat).
     *
     * @return array{context: ProjectContext, quota: array<string, mixed>}
     */
    public function suggestContext(User $user, Project $project): array
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền thao tác trên dự án này.');
        }

        $project->loadMissing([
            'chapters' => fn ($q) => $q->orderBy('chapter_number'),
            'chapters.events' => fn ($q) => $q->orderBy('event_order'),
            'storySource',
            'visualStyle',
            'storytellingStyle',
            'context',
        ]);

        $storyDigest = $this->buildStoryDigestForContext($project);
        if ($storyDigest === '') {
            throw new RuntimeException('Dự án chưa có nội dung truyện. Vui lòng nhập truyện ở Công đoạn 1 trước khi nhờ AI đề xuất bối cảnh.');
        }

        $guard = $this->providerGuard ?? app(ProviderGuardService::class);
        $chatModel = $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');
        $this->aiQuotaService->ensureCanChat($user);

        [$systemPrompt, $userPrompt] = $this->buildSuggestContextPrompts($project, $storyDigest);

        try {
            $response = $this->gemini->generateStructuredScriptResponse($systemPrompt, [
                ['role' => 'user', 'text' => $userPrompt],
            ], $chatModel?->model_code);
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

        $normalized = $this->normalizeSuggestedContext($response);
        if (empty(array_filter($normalized, fn (?string $v) => $v !== null && $v !== ''))) {
            throw new RuntimeException('AI chưa trích xuất được bối cảnh hợp lệ từ truyện. Vui lòng thử lại.');
        }

        return DB::transaction(function () use ($user, $project, $normalized, $chatModel) {
            /** @var ProjectContext $context */
            $context = $project->context()->updateOrCreate(
                ['project_id' => $project->id],
                array_merge($normalized, ['source' => 'ai'])
            );

            $quota = $this->aiQuotaService->consumeChatTurn($user, $project->id, [
                'feature' => 'suggest_context',
                'model' => $chatModel?->model_code ?? config('services.gemini.model', 'gemini-3.5-flash-lite'),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'SUGGEST_PROJECT_CONTEXT',
                'entity_name' => 'project_contexts',
                'entity_id' => (string) $context->id,
                'meta_json' => json_encode(['source' => 'ai']),
                'created_at' => now(),
            ]);

            return [
                'context' => $context->fresh(),
                'quota' => $quota,
            ];
        });
    }

    private function buildStoryDigestForContext(Project $project): string
    {
        $parts = [];
        $chapters = $project->chapters;

        if ($chapters->isNotEmpty()) {
            foreach ($chapters->take(12) as $chapter) {
                $chapterTitle = trim((string) ($chapter->title ?: "Chương {$chapter->chapter_number}"));
                $block = ["### {$chapterTitle}"];

                if (filled($chapter->summary)) {
                    $block[] = 'Tóm tắt: '.trim((string) $chapter->summary);
                }

                if ($chapter->events->isNotEmpty()) {
                    $eventLines = [];
                    foreach ($chapter->events->take(20) as $event) {
                        $loc = filled($event->location_setting) ? "[{$event->location_setting}] " : '';
                        $chars = is_array($event->characters_json) && ! empty($event->characters_json)
                            ? ' (Nhân vật: '.implode(', ', array_slice($event->characters_json, 0, 6)).')'
                            : '';
                        $eventLines[] = '- '.$loc.trim((string) $event->description).$chars;
                    }
                    $block[] = "Các sự kiện đã bóc tách:\n".implode("\n", $eventLines);
                }

                $rawChapter = trim((string) ($chapter->content ?? ''));
                if ($rawChapter !== '') {
                    $maxLen = $chapter->events->isNotEmpty() ? 1000 : 2200;
                    $block[] = 'Trích đoạn truyện: '.$this->excerptText($rawChapter, $maxLen);
                }

                $parts[] = implode("\n", $block);
            }
        } elseif (filled($project->storySource?->raw_content)) {
            $parts[] = "Nội dung truyện gốc:\n".$this->excerptText((string) $project->storySource->raw_content, 6000);
        }

        return trim(implode("\n\n", $parts));
    }

    private function excerptText(string $text, int $maxChars): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if (mb_strlen($clean) <= $maxChars) {
            return $clean;
        }

        $segment = max(120, intdiv($maxChars - 30, 3));
        $head = mb_substr($clean, 0, $segment);
        $midStart = max(0, intdiv(mb_strlen($clean) - $segment, 2));
        $mid = mb_substr($clean, $midStart, $segment);
        $tail = mb_substr($clean, -$segment);

        return "{$head} ... {$mid} ... {$tail}";
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function buildSuggestContextPrompts(Project $project, string $storyDigest): array
    {
        $langNote = $project->target_language === 'en'
            ? 'Write the first 7 fields (era, place, people, costume, architecture, signage_text, life_details) in natural, concise English.'
            : 'Viết 7 trường đầu (era, place, people, costume, architecture, signage_text, life_details) bằng tiếng Việt ngắn gọn, giàu tính thị giác.';

        $systemPrompt = <<<PROMPT
Bạn là Giám đốc Hình ảnh & Bối cảnh (Production Designer) cho dự án phim ngắn AI.
Nhiệm vụ: Đọc nội dung truyện và các sự kiện đã phân tích để đề xuất chính xác 8 trường Bối cảnh (`project_contexts`) giúp đồng bộ kịch bản, tạo hình nhân vật và tạo khung hình/video ở các bước sau.

Trả về DUY NHẤT một JSON object hợp lệ với đúng 8 khóa sau:
{
  "era": "Thời đại, năm hoặc triều đại lịch sử (<= 200 ký tự)",
  "place": "Địa điểm, quốc gia, vùng miền, khí hậu/không gian chính (<= 400 ký tự)",
  "people": "Đặc điểm con người, dân tộc, độ tuổi/dáng vẻ đặc trưng (<= 400 ký tự)",
  "costume": "Trang phục chủ đạo theo thời đại và tầng lớp nhân vật (<= 400 ký tự)",
  "architecture": "Kiến trúc nhà cửa, đường phố, nội thất, cảnh quan đặc trưng (<= 400 ký tự)",
  "signage_text": "Ngôn ngữ chữ viết trên biển hiệu, sách báo, hoặc 'Không có chữ hiện đại' (<= 200 ký tự)",
  "life_details": "Đạo cụ, tiền tệ, ẩm thực, phương tiện, tập quán đời sống xuất hiện trong truyện (<= 400 ký tự)",
  "negative_prompt": "Danh sách yếu tố CẤM xuất hiện bằng tiếng Anh (ngắn gọn, cách nhau bằng dấu phẩy), gồm các chi tiết lệch thời đại/văn hóa và các từ khóa chống lỗi AI như: deformed hands, extra fingers, distorted face, watermark, text, blurry"
}

Quy tắc:
- {$langNote}
- Bám sát dữ kiện thực tế trong truyện, không bịa đặt bối cảnh của quốc gia khác nếu truyện có dấu ấn văn hóa rõ ràng.
- Riêng `negative_prompt` viết bằng cụm từ tiếng Anh chuẩn cho mô hình tạo ảnh/video AI để chặn vật thể lạc quẻ và lỗi giải phẫu.
PROMPT;

        $metaLines = [
            "Tên dự án: {$project->title}",
            "Loại hình: {$project->project_type}",
            "Thể loại: {$project->genre}",
            "Khung hình: {$project->aspect_ratio}",
        ];
        if (filled($project->visualStyle?->name)) {
            $metaLines[] = "Phong cách hình ảnh: {$project->visualStyle->name}";
        }
        if (filled($project->storytellingStyle?->name)) {
            $metaLines[] = "Phong cách kể chuyện: {$project->storytellingStyle->name}";
        }
        if (filled($project->summary)) {
            $metaLines[] = "Tóm tắt dự án: {$project->summary}";
        }

        $userPrompt = implode("\n", $metaLines)."\n\n=== DỮ LIỆU TRUYỆN ===\n{$storyDigest}";

        return [$systemPrompt, $userPrompt];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    private function normalizeSuggestedContext(array $raw): array
    {
        $limits = [
            'era' => 255,
            'people' => 500,
            'place' => 500,
            'costume' => 500,
            'architecture' => 500,
            'signage_text' => 255,
            'life_details' => 500,
            'negative_prompt' => 2000,
        ];

        $normalized = [];
        foreach ($limits as $key => $maxLen) {
            $val = $raw[$key] ?? null;
            if (is_array($val)) {
                $val = implode(', ', array_filter(array_map('strval', $val)));
            }
            if (! is_string($val)) {
                $normalized[$key] = null;

                continue;
            }
            $trimmed = trim($val);
            $normalized[$key] = $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLen);
        }

        return $normalized;
    }
}

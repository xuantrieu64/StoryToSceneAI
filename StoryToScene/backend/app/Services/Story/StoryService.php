<?php

namespace App\Services\Story;

use App\Exceptions\QuotaExceededException;
use App\Models\AiModel;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\Project;
use App\Models\StorySource;
use App\Models\User;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Ai\ProviderGuardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoryService
{
    public const MAX_IMPORT_WORDS = 200000;

    public function countWords(string $text): int
    {
        $trimmed = trim($this->normalizeText($text));
        if ($trimmed === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', $trimmed) ?: []);
    }

    public function normalizeText(string $raw): string
    {
        $normalized = preg_replace('/\r\n?/', "\n", $raw) ?? $raw;

        // Loại bỏ các dòng rác tên miền/watermark thường lẫn khi copy truyện từ web
        $cleaned = preg_replace('/^(?:https?:\/\/)?(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|io|ai|vn|info)(?:\/\S*)?$/imu', '', $normalized) ?? $normalized;
        $cleaned = preg_replace('/\b(?:vivawalls\.com|seaart\.ai|wallscloud\.net)\b/iu', '', $cleaned) ?? $cleaned;

        return trim((string) (preg_replace("/\n{3,}/", "\n\n", $cleaned) ?? $cleaned));
    }

    public function getStory(User $user, Project $project): array
    {
        $this->authorizeProject($user, $project);

        $storySource = $project->storySource()->first();
        $chapters = $project->chapters()
            ->withCount('events')
            ->orderBy('chapter_number')
            ->get();

        $latestImport = $chapters->max('created_at');

        return [
            'source' => $storySource?->raw_content ?? '',
            'source_type' => $storySource?->source_type ?? 'text',
            'file_name' => $storySource?->file_name,
            'source_word_count' => (int) ($storySource?->word_count ?? 0),
            'source_saved_at' => $storySource?->updated_at?->toIso8601String(),
            'imported_at' => $latestImport?->toIso8601String(),
            'chapters' => $chapters,
        ];
    }

    public function saveSource(User $user, Project $project, array $data): StorySource
    {
        $this->authorizeProject($user, $project);

        $rawContent = $this->normalizeText((string) $data['source']);
        $wordCount = $this->countWords($rawContent);
        $this->enforceStoryWordLimit($user, $wordCount);

        return DB::transaction(function () use ($user, $project, $data, $rawContent, $wordCount) {
            $storySource = StorySource::updateOrCreate(
                ['project_id' => $project->id],
                [
                    'source_type' => $data['source_type'] ?? 'text',
                    'file_name' => $data['file_name'] ?? null,
                    'raw_content' => $rawContent,
                    'word_count' => $wordCount,
                ]
            );

            if ($project->chapters()->count() === 0) {
                $project->update(['word_count' => $wordCount]);
            }

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'SAVE_STORY_SOURCE',
                'entity_name' => 'story_sources',
                'entity_id' => (string) $storySource->id,
                'meta_json' => json_encode(['word_count' => $wordCount]),
                'created_at' => now(),
            ]);

            return $storySource;
        });
    }

    /**
     * Dùng Gemini AI mở rộng ý tưởng ngắn (1-3 câu) thành văn bản truyện giàu hình ảnh, đối thoại tự nhiên và tự điền bối cảnh nếu chưa có.
     *
     * @return array{generated_text: string, chapter_title: string, context_saved: bool, quota: array<string, mixed>}
     */
    public function generateFromIdea(User $user, Project $project, string $idea, int $targetSeconds = 60): array
    {
        $this->authorizeProject($user, $project);
        $project->loadMissing(['visualStyle', 'storytellingStyle', 'context']);

        $gemini = app(GeminiService::class);
        $quotaService = app(AiQuotaService::class);
        $guard = app(ProviderGuardService::class);

        $chatModel = $guard->ensureCanRunTask(AiModel::TASK_CHAT, 'gemini');
        $quotaService->ensureCanChat($user);

        $lang = $project->target_language === 'en' ? 'English' : 'Tiếng Việt';
        $styleName = $project->visualStyle?->name ?? 'Điện ảnh người thật';
        $storytellingName = $project->storytellingStyle?->name ?? 'Tự sự giàu cảm xúc';

        $systemPrompt = <<<PROMPT
Bạn là Nhà biên kịch Video Ngắn & Tác giả Sáng tạo cho nền tảng StoryToScene.
Nhiệm vụ: Từ ý tưởng ngắn gọn của người dùng (kể cả người không rành viết kịch bản), hãy viết thành một câu chuyện ngắn hoàn chỉnh, giàu tính thị giác để hệ thống dễ dàng tách chương -> phân cảnh -> tạo ảnh -> lồng tiếng -> dựng video chất lượng cao.

THÔNG TIN DỰ ÁN:
- Tên dự án: {$project->title}
- Thể loại: {$project->genre}
- Tỉ lệ khung hình: {$project->aspect_ratio}
- Phong cách hình ảnh: {$styleName}
- Phong cách kể chuyện: {$storytellingName}
- Ngôn ngữ: {$lang}
- Thời lượng video mục tiêu: khoảng {$targetSeconds} giây.

YÊU CẦU BẮT BUỘC:
1. Định dạng phần đầu văn bản là tiêu đề chương chuẩn: `Chương 1: [Tên chương cuốn hút]`.
2. Chia rõ không gian cố định (kiến trúc, tường, cửa sổ, bàn ghế, ánh sáng), ngoại hình & đồng phục/bảng tên từng nhân vật (giữ nhất quán từ đầu đến cuối).
3. Nếu là cảnh tranh luận/hài kịch/hành động nhanh: mở thẳng vào câu Hook kích thích tranh luận ở dòng đầu tiên, viết các lượt đối đáp NGẮN GỌN (mỗi lượt 5-15 từ, tự nhiên như đời thực), xen kẽ mô tả hành động cụ thể (cười khẩy, nhíu mày, vung tay, bật dậy khỏi ghế, xô vai, quay đầu về cửa) và tiếng động hiện trường.
4. Trả về DUY NHẤT JSON hợp lệ:
{
  "chapter_title": "Tên chương ngắn gọn",
  "story_text": "Chương 1: Tên chương...\n\nNội dung truyện chi tiết giàu hình ảnh, đối thoại và hành động...",
  "context_suggestion": {
    "era": "Thời đại/năm (<=200 ký tự)",
    "place": "Địa điểm/không gian chính chi tiết (<=400 ký tự)",
    "people": "Đặc điểm nhân vật xuất hiện (<=400 ký tự)",
    "costume": "Trang phục, bảng tên, phụ kiện cố định (<=400 ký tự)",
    "architecture": "Kiến trúc phòng/cảnh vật cố định (<=400 ký tự)",
    "signage_text": "Chữ viết trên bảng tên/cửa lớp/giấy tờ (<=200 ký tự)",
    "life_details": "Đạo cụ, bàn ghế, ánh sáng, âm thanh đời sống (<=400 ký tự)",
    "negative_prompt": "English negative prompt preventing AI artifacts (deformed hands, extra fingers, distorted face, mismatched outfits, watermark, blurry)"
  }
}
PROMPT;

        $payload = Cache::lock("ai_chat:user:{$user->id}", 30)->block(10, function () use ($user, $project, $idea, $gemini, $guard, $chatModel, $systemPrompt) {
            try {
                return $gemini->generateStructuredScriptResponse($systemPrompt, [
                    ['role' => 'user', 'text' => "Ý tưởng video của tôi:\n".trim($idea)],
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
        });

        $storyText = trim((string) ($payload['story_text'] ?? ''));
        if ($storyText === '') {
            throw new \RuntimeException('AI chưa tạo được nội dung truyện từ ý tưởng này. Vui lòng mô tả cụ thể hơn và thử lại.');
        }

        if (! preg_match('/^(?:Chương|Chapter|Hồi)\s+\d+/imu', $storyText)) {
            $title = trim((string) ($payload['chapter_title'] ?? $project->title ?: 'Mở đầu'));
            $storyText = "Chương 1: {$title}\n\n{$storyText}";
        }

        $storyText = $this->normalizeText($storyText);
        $contextSaved = false;

        $quota = DB::transaction(function () use ($user, $project, $payload, $quotaService, $chatModel, &$contextSaved) {
            if ($project->context === null && is_array($payload['context_suggestion'] ?? null)) {
                $rawCtx = $payload['context_suggestion'];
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
                    $contextSaved = true;
                }
            }

            return $quotaService->consumeChatTurn($user, $project->id, [
                'feature' => 'story_from_idea',
                'model' => $chatModel?->model_code ?? config('services.gemini.model'),
            ]);
        });

        return [
            'generated_text' => $storyText,
            'chapter_title' => trim((string) ($payload['chapter_title'] ?? 'Chương 1')),
            'context_saved' => $contextSaved,
            'quota' => $quota,
        ];
    }

    public function importChapters(User $user, Project $project, array $data): Collection
    {
        $this->authorizeProject($user, $project);

        $preparedChapters = [];
        $totalWords = 0;

        foreach ($data['chapters'] as $item) {
            $content = trim($this->normalizeText((string) $item['content']));
            $wordCount = $this->countWords($content);
            $totalWords += $wordCount;

            $volume = trim((string) ($item['volume'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));

            $preparedChapters[] = [
                'chapter_number' => (int) $item['index'],
                'section_type' => mb_substr($volume !== '' ? $volume : 'Chính văn', 0, 30),
                'title' => $title !== '' ? mb_substr($title, 0, 255) : null,
                'content' => $content,
                'word_count' => $wordCount,
            ];
        }

        if ($totalWords > self::MAX_IMPORT_WORDS) {
            throw ValidationException::withMessages([
                'chapters' => ['Tổng số chữ vượt quá giới hạn '.number_format(self::MAX_IMPORT_WORDS).' chữ.'],
            ]);
        }

        $this->enforceStoryWordLimit($user, $totalWords);

        return DB::transaction(function () use ($user, $project, $data, $preparedChapters, $totalWords) {
            if (isset($data['source']) && trim((string) $data['source']) !== '') {
                $rawContent = $this->normalizeText((string) $data['source']);
                StorySource::updateOrCreate(
                    ['project_id' => $project->id],
                    [
                        'source_type' => $data['source_type'] ?? 'text',
                        'file_name' => $data['file_name'] ?? null,
                        'raw_content' => $rawContent,
                        'word_count' => $this->countWords($rawContent),
                    ]
                );
            }

            $existingChapterIds = $project->chapters()->pluck('id');
            if ($existingChapterIds->isNotEmpty()) {
                Event::whereIn('chapter_id', $existingChapterIds)->delete();
                $project->chapters()->delete();
            }

            foreach ($preparedChapters as $chapterData) {
                $project->chapters()->create($chapterData);
            }

            $project->update([
                'word_count' => $totalWords,
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'IMPORT_STORY_CHAPTERS',
                'entity_name' => 'chapters',
                'entity_id' => (string) $project->id,
                'meta_json' => json_encode([
                    'chapter_count' => count($preparedChapters),
                    'word_count' => $totalWords,
                ]),
                'created_at' => now(),
            ]);

            return $project->chapters()
                ->withCount('events')
                ->orderBy('chapter_number')
                ->get();
        });
    }

    public function updateChapter(User $user, Project $project, Chapter $chapter, array $data): Chapter
    {
        $this->authorizeChapter($user, $project, $chapter);

        if (isset($data['index'])) {
            $newNumber = (int) $data['index'];
            $duplicate = $project->chapters()
                ->where('chapter_number', $newNumber)
                ->where('id', '!=', $chapter->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'index' => ["Đã có chương số {$newNumber}."],
                ]);
            }
        }

        return DB::transaction(function () use ($project, $chapter, $data) {
            $updates = [];

            if (isset($data['index'])) {
                $updates['chapter_number'] = (int) $data['index'];
            }

            if (array_key_exists('volume', $data)) {
                $volume = trim((string) ($data['volume'] ?? ''));
                $updates['section_type'] = mb_substr($volume !== '' ? $volume : 'Chính văn', 0, 30);
            }

            if (array_key_exists('title', $data)) {
                $title = trim((string) ($data['title'] ?? ''));
                $updates['title'] = $title !== '' ? mb_substr($title, 0, 255) : null;
            }

            if (array_key_exists('content', $data)) {
                $content = trim($this->normalizeText((string) $data['content']));
                $updates['content'] = $content;
                $updates['word_count'] = $this->countWords($content);
            }

            if (! empty($updates)) {
                $chapter->update($updates);
                $project->update([
                    'word_count' => (int) $project->chapters()->sum('word_count'),
                ]);
            }

            return $chapter->fresh()->loadCount('events');
        });
    }

    public function deleteChapters(User $user, Project $project, array $chapterIds): int
    {
        $this->authorizeProject($user, $project);

        return DB::transaction(function () use ($user, $project, $chapterIds) {
            $targetIds = $project->chapters()
                ->whereIn('id', $chapterIds)
                ->pluck('id');

            if ($targetIds->isEmpty()) {
                return 0;
            }

            Event::whereIn('chapter_id', $targetIds)->delete();
            $deleted = $project->chapters()->whereIn('id', $targetIds)->delete();

            $project->update([
                'word_count' => (int) $project->chapters()->sum('word_count'),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'project_id' => $project->id,
                'action' => 'DELETE_STORY_CHAPTERS',
                'entity_name' => 'chapters',
                'entity_id' => (string) $project->id,
                'meta_json' => json_encode(['deleted_count' => $deleted]),
                'created_at' => now(),
            ]);

            return $deleted;
        });
    }

    public function getChapterEvents(User $user, Project $project, Chapter $chapter): Chapter
    {
        $this->authorizeChapter($user, $project, $chapter);

        return $chapter
            ->load(['events' => fn ($query) => $query->orderBy('event_order')])
            ->loadCount('events');
    }

    public function authorizeProject(User $user, Project $project): void
    {
        if ($project->user_id !== $user->id) {
            throw new AuthorizationException('Bạn không có quyền truy cập dự án này.');
        }
    }

    public function authorizeChapter(User $user, Project $project, Chapter $chapter): void
    {
        $this->authorizeProject($user, $project);

        if ($chapter->project_id !== $project->id) {
            throw new AuthorizationException('Chương không thuộc dự án này.');
        }
    }

    private function enforceStoryWordLimit(User $user, int $wordCount): void
    {
        $plan = $user->currentPlan();
        $maxWords = (int) ($plan?->max_story_words ?? 0);

        if ($maxWords > 0 && $wordCount > $maxWords) {
            throw new QuotaExceededException(
                "Nội dung truyện ({$wordCount} từ) vượt quá giới hạn {$maxWords} từ của gói {$plan?->name}. Vui lòng nâng cấp gói hoặc rút gọn nội dung."
            );
        }
    }
}

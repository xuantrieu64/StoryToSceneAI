<?php

namespace App\Services\Story;

use App\Models\Chapter;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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

    public function __construct(private StoryService $storyService)
    {
    }

    /**
     * Phân tích sự kiện cho các chương được chọn (hoặc toàn bộ chương của dự án).
     */
    public function analyzeChapters(User $user, Project $project, array $chapterIds = []): Collection
    {
        $this->storyService->authorizeProject($user, $project);

        $query = $project->chapters()->orderBy('chapter_number');
        if (!empty($chapterIds)) {
            $query->whereIn('id', $chapterIds);
        }

        $chapters = $query->get();

        if ($chapters->isEmpty()) {
            throw ValidationException::withMessages([
                'chapters' => ['Dự án chưa có chương nào để phân tích sự kiện.'],
            ]);
        }

        $defaultPlace = $project->context?->place ?: 'Không gian truyện';
        $analyzedCount = 0;
        $totalEvents = 0;

        foreach ($chapters as $chapter) {
            $analysis = $this->analyzeSingleChapter($chapter, $defaultPlace);

            DB::transaction(function () use ($chapter, $analysis) {
                $chapter->events()->delete();

                foreach ($analysis['events'] as $eventData) {
                    $chapter->events()->create($eventData);
                }

                $chapter->update([
                    'summary' => $analysis['summary'],
                    'events_analyzed_at' => now(),
                ]);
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
            ]),
            'created_at' => now(),
        ]);

        return $project->chapters()
            ->withCount('events')
            ->orderBy('chapter_number')
            ->get();
    }

    /**
     * Phân tích một chương thành tóm tắt và danh sách sự kiện có cấu trúc.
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
                        'estimated_seconds' => 10,
                        'tags_json' => ['mở đầu'],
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

            $events[] = [
                'event_order' => $order,
                'description' => $this->buildDescription($segment),
                'location_setting' => $location,
                'characters_json' => $characters,
                'hook_level' => $hook['level'],
                'hook_note' => $hook['note'],
                'pacing' => $pacing,
                'estimated_seconds' => max(8, min(15, (int) round($wordCount / 10))),
                'tags_json' => $tags,
            ];
        }

        $summary = $this->buildChapterSummary($events, $chapter);

        return [
            'summary' => $summary,
            'events' => $events,
        ];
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

        if (!empty($buffer)) {
            if (!empty($beats) && $bufferWords < 35) {
                $beats[count($beats) - 1] .= "\n" . implode("\n", $buffer);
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
            $candidate = $result === '' ? $sentence : $result . ' ' . $sentence;
            if (mb_strlen($candidate) > 240 && $result !== '') {
                break;
            }
            $result = $candidate;
        }

        if (mb_strlen($result) > 260) {
            return rtrim(mb_substr($result, 0, 237)) . '...';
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
                if (!in_array($name, self::STOP_WORDS, true)) {
                    $found[$name] = true;
                }
            }
        }

        // 2. Tên riêng 2-3 từ viết hoa chữ cái đầu (ví dụ: Minh Anh, Lâm Phong)
        if (preg_match_all('/\b(\p{Lu}\p{Ll}+(?:\s+\p{Lu}\p{Ll}+){1,2})\b/u', $segment, $nameMatches)) {
            foreach ($nameMatches[1] as $name) {
                $firstWord = explode(' ', $name)[0];
                if (!in_array($firstWord, self::STOP_WORDS, true)) {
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

        if (!$hasDialogue && $wordCount >= 140) {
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

        $combined = mb_substr($first, 0, 150) . ' ... ' . mb_substr($highlight, 0, 150);

        return mb_substr($combined, 0, 320);
    }
}

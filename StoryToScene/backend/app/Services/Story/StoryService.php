<?php

namespace App\Services\Story;

use App\Exceptions\QuotaExceededException;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\Project;
use App\Models\StorySource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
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

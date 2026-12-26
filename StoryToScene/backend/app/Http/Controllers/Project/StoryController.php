<?php

namespace App\Http\Controllers\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Story\AnalyzeStoryRequest;
use App\Http\Requests\Story\BulkDeleteChaptersRequest;
use App\Http\Requests\Story\GenerateStoryFromIdeaRequest;
use App\Http\Requests\Story\ImportStoryRequest;
use App\Http\Requests\Story\SaveStorySourceRequest;
use App\Http\Requests\Story\UpdateChapterRequest;
use App\Http\Resources\ChapterResource;
use App\Http\Resources\EventResource;
use App\Models\Chapter;
use App\Models\Project;
use App\Services\Story\StoryAnalysisService;
use App\Services\Story\StoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoryController extends Controller
{
    public function __construct(
        private StoryService $storyService,
        private StoryAnalysisService $storyAnalysisService,
    ) {}

    public function show(Request $request, Project $project): JsonResponse
    {
        $story = $this->storyService->getStory($request->user(), $project);

        return response()->json([
            'data' => [
                'source' => $story['source'],
                'source_type' => $story['source_type'],
                'file_name' => $story['file_name'],
                'source_word_count' => $story['source_word_count'],
                'source_saved_at' => $story['source_saved_at'],
                'imported_at' => $story['imported_at'],
                'chapters' => ChapterResource::collection($story['chapters']),
            ],
        ]);
    }

    public function saveSource(SaveStorySourceRequest $request, Project $project): JsonResponse
    {
        $storySource = $this->storyService->saveSource(
            $request->user(),
            $project,
            $request->validated()
        );

        return response()->json([
            'message' => 'Đã lưu bản gốc truyện.',
            'data' => [
                'source' => $storySource->raw_content,
                'source_type' => $storySource->source_type,
                'file_name' => $storySource->file_name,
                'word_count' => (int) $storySource->word_count,
                'source_saved_at' => $storySource->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function generateFromIdea(GenerateStoryFromIdeaRequest $request, Project $project): JsonResponse
    {
        $result = $this->storyService->generateFromIdea(
            $request->user(),
            $project,
            (string) $request->validated('idea'),
            (int) ($request->validated('target_seconds') ?? 60)
        );

        return response()->json([
            'message' => 'AI đã viết truyện từ ý tưởng của bạn.',
            'data' => $result,
        ]);
    }

    public function import(ImportStoryRequest $request, Project $project): JsonResponse
    {
        $chapters = $this->storyService->importChapters(
            $request->user(),
            $project,
            $request->validated()
        );

        return response()->json([
            'message' => 'Đã nhập '.$chapters->count().' chương vào dự án.',
            'data' => [
                'imported_at' => now()->toIso8601String(),
                'chapters' => ChapterResource::collection($chapters),
            ],
        ]);
    }

    public function updateChapter(UpdateChapterRequest $request, Project $project, Chapter $chapter): JsonResponse
    {
        $updated = $this->storyService->updateChapter(
            $request->user(),
            $project,
            $chapter,
            $request->validated()
        );

        return response()->json([
            'message' => 'Đã cập nhật chương.',
            'data' => new ChapterResource($updated),
        ]);
    }

    public function destroyChapter(Request $request, Project $project, Chapter $chapter): JsonResponse
    {
        $this->storyService->authorizeChapter($request->user(), $project, $chapter);
        $this->storyService->deleteChapters($request->user(), $project, [$chapter->id]);

        return response()->json([
            'message' => 'Đã xóa chương.',
        ]);
    }

    public function bulkDestroyChapters(BulkDeleteChaptersRequest $request, Project $project): JsonResponse
    {
        $deleted = $this->storyService->deleteChapters(
            $request->user(),
            $project,
            $request->validated('chapter_ids')
        );

        return response()->json([
            'message' => "Đã xóa {$deleted} chương.",
            'deleted_count' => $deleted,
        ]);
    }

    public function analyze(AnalyzeStoryRequest $request, Project $project): JsonResponse
    {
        $chapters = $this->storyAnalysisService->analyzeChapters(
            $request->user(),
            $project,
            $request->validated('chapter_ids', [])
        );

        return response()->json([
            'message' => 'Phân tích sự kiện hoàn tất.',
            'data' => [
                'chapters' => ChapterResource::collection($chapters),
            ],
        ]);
    }

    public function chapterEvents(Request $request, Project $project, Chapter $chapter): JsonResponse
    {
        $loaded = $this->storyService->getChapterEvents($request->user(), $project, $chapter);

        return response()->json([
            'data' => [
                'chapter' => new ChapterResource($loaded),
                'events' => EventResource::collection($loaded->events),
            ],
        ]);
    }
}

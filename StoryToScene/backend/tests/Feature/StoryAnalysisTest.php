<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\VisualStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoryAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function createProjectFor(User $user): Project
    {
        $visualStyle = VisualStyle::create([
            'name' => 'Anime 90s',
            'style_prompt' => 'anime 90s style',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic narration',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Đêm Mưa Phố Cổ',
            'genre' => 'Trinh thám',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
    }

    public function test_user_can_save_source_import_chapters_and_analyze_events(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        Sanctum::actingAs($user);

        // 1. Save story source (Bước 1)
        $rawSource = "Chương 1: Lá thư lúc nửa đêm\nTại phòng làm việc, Minh Anh mở lá thư cũ.\nĐột nhiên tiếng gõ cửa vang lên khiến cô sững sờ!\n\nChương 2: Cuộc gặp gỡ\nLâm Phong bước vào quán cà phê dưới cơn mưa.";

        $this->putJson("/api/v1/projects/{$project->id}/story/source", [
            'source' => $rawSource,
            'source_type' => 'text',
        ])->assertOk()
            ->assertJsonPath('data.source', $rawSource);

        // 2. Import chapters (Bước 2)
        $importResponse = $this->postJson("/api/v1/projects/{$project->id}/story/import", [
            'source' => $rawSource,
            'chapters' => [
                [
                    'index' => 1,
                    'volume' => 'Chính văn',
                    'title' => 'Lá thư lúc nửa đêm',
                    'content' => "Tại phòng làm việc, Minh Anh mở lá thư cũ.\nĐột nhiên tiếng gõ cửa vang lên khiến cô sững sờ!",
                ],
                [
                    'index' => 2,
                    'volume' => 'Chính văn',
                    'title' => 'Cuộc gặp gỡ',
                    'content' => 'Lâm Phong bước vào quán cà phê dưới cơn mưa.',
                ],
            ],
        ])->assertOk()
            ->assertJsonCount(2, 'data.chapters');

        $chapterId = $importResponse->json('data.chapters.0.id');

        // 3. Project show returns updated chapter_count
        $this->getJson("/api/v1/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('project.chapter_count', 2);

        // 4. Analyze story events
        $analyzeResponse = $this->postJson("/api/v1/projects/{$project->id}/story/analyze", [
            'chapter_ids' => [(int) $chapterId],
        ])->assertOk();

        $firstChapter = collect($analyzeResponse->json('data.chapters'))
            ->firstWhere('id', $chapterId);

        $this->assertNotNull($firstChapter['eventsAnalyzedAt']);
        $this->assertGreaterThanOrEqual(1, $firstChapter['eventsCount']);

        // 5. Fetch analyzed events for chapter
        $this->getJson("/api/v1/projects/{$project->id}/chapters/{$chapterId}/events")
            ->assertOk()
            ->assertJsonPath('data.chapter.id', $chapterId)
            ->assertJsonStructure([
                'data' => [
                    'chapter' => ['id', 'index', 'title', 'summary', 'eventsCount', 'eventsAnalyzedAt'],
                    'events' => [
                        '*' => ['id', 'event_order', 'description', 'location_setting', 'characters', 'hook_level', 'pacing', 'estimated_seconds', 'tags'],
                    ],
                ],
            ]);
    }

    public function test_user_can_edit_and_delete_chapters(): void
    {
        $user = User::factory()->create();
        $project = $this->createProjectFor($user);
        Sanctum::actingAs($user);

        $ch1 = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'section_type' => 'Chính văn',
            'title' => 'Mở đầu',
            'content' => 'Nội dung chương một.',
            'word_count' => 4,
        ]);

        $ch2 = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 2,
            'section_type' => 'Chính văn',
            'title' => 'Tiếp theo',
            'content' => 'Nội dung chương hai.',
            'word_count' => 4,
        ]);

        // Duplicate chapter number rejected
        $this->patchJson("/api/v1/projects/{$project->id}/chapters/{$ch1->id}", [
            'index' => 2,
        ])->assertUnprocessable();

        // Valid update
        $this->patchJson("/api/v1/projects/{$project->id}/chapters/{$ch1->id}", [
            'index' => 3,
            'volume' => 'Tập 1',
            'title' => 'Mở đầu (sửa)',
            'content' => 'Nội dung mới dài hơn trước.',
        ])->assertOk()
            ->assertJsonPath('data.index', 3)
            ->assertJsonPath('data.volume', 'Tập 1')
            ->assertJsonPath('data.wordCount', 6);

        // Bulk delete
        $this->postJson("/api/v1/projects/{$project->id}/chapters/bulk-delete", [
            'chapter_ids' => [$ch1->id, $ch2->id],
        ])->assertOk()
            ->assertJsonPath('deleted_count', 2);

        $this->assertDatabaseCount('chapters', 0);
    }

    public function test_other_user_cannot_access_project_story(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $project = $this->createProjectFor($owner);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/projects/{$project->id}/story")
            ->assertForbidden();
    }
}

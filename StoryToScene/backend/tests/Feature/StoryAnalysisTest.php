<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Plan;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        config(['services.gemini.api_key' => '']);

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

    public function test_gemini_cinematic_event_analysis_persists_meta_and_consumes_chat_quota(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-3.5-flash-lite']);

        $plan = Plan::create([
            'code' => 'free',
            'name' => 'Miễn phí',
            'price_vnd' => 0,
            'duration_days' => 0,
            'max_active_projects' => 1,
            'max_story_words' => 10000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 10,
            'daily_std_images_limit' => 5,
            'daily_prem_images_limit' => 0,
            'voice_chars_per_cycle' => 0,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $quota = UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $project = $this->createProjectFor($user);
        $chapter = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'section_type' => 'Chính văn',
            'title' => 'Lá thư dưới mưa',
            'content' => 'Dưới màn mưa nặng hạt, Minh Anh siết chặt phong thư đã nhòe mực trước cổng nhà cũ.',
            'word_count' => 18,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'summary' => 'Mở đầu bí ẩn với phong thư nhòe mực dưới mưa.',
                                'events' => [
                                    [
                                        'event_order' => 1,
                                        'arc_phase' => 'opening_hook',
                                        'emotion' => 'dằn vặt',
                                        'description' => 'Minh Anh đứng trước cổng nhà cũ dưới mưa nặng hạt, tay siết phong thư nhòe mực.',
                                        'visual_action' => 'Đặc tả bàn tay run siết chặt phong thư ướt nhòe mực dưới làn mưa đêm.',
                                        'inner_voice_hook' => 'Có những lời hứa... chưa kịp nói ra đã trôi theo mùa mưa năm ấy.',
                                        'location_setting' => 'Cổng nhà cũ · Đêm mưa',
                                        'characters' => ['Minh Anh'],
                                        'key_objects' => ['Phong thư nhòe mực'],
                                        'suggested_shot_size' => 'Đặc tả',
                                        'suggested_camera_movement' => 'Đẩy chậm vào',
                                        'sound_ambience' => 'Tiếng mưa rơi nặng hạt và giấy ướt sột soạt',
                                        'hook_level' => 'high',
                                        'hook_note' => 'Hình ảnh ẩn dụ mở màn',
                                        'pacing' => 'slow',
                                        'estimated_seconds' => 4,
                                        'tags' => ['mở đầu', 'nội tâm'],
                                    ],
                                ],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/projects/{$project->id}/story/analyze", [
            'chapter_ids' => [$chapter->id],
        ])->assertOk();

        $this->assertSame(1, (int) $quota->fresh()->used_ai_chats);

        $this->getJson("/api/v1/projects/{$project->id}/chapters/{$chapter->id}/events")
            ->assertOk()
            ->assertJsonPath('data.events.0.cinematic_meta.arc_phase', 'opening_hook')
            ->assertJsonPath('data.events.0.cinematic_meta.suggested_shot_size', 'Đặc tả')
            ->assertJsonPath('data.events.0.cinematic_meta.suggested_camera_movement', 'Đẩy chậm vào')
            ->assertJsonPath('data.events.0.cinematic_meta.key_objects.0', 'Phong thư nhòe mực');
    }

    public function test_generate_story_from_idea_returns_story_and_auto_saves_context(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-3.5-flash-lite']);

        $plan = Plan::create([
            'code' => 'free',
            'name' => 'Miễn phí',
            'price_vnd' => 0,
            'duration_days' => 0,
            'max_active_projects' => 1,
            'max_story_words' => 10000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 10,
            'daily_std_images_limit' => 5,
            'daily_prem_images_limit' => 0,
            'voice_chars_per_cycle' => 0,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $quota = UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $project = $this->createProjectFor($user);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'chapter_title' => 'Tranh luận Quả bóng vàng',
                                'story_text' => "Chương 1: Tranh luận Quả bóng vàng\n\nTrong phòng học Việt Nam tường kem, Rô Nan Đô quay sang hỏi Leo Mes Si.",
                                'context_suggestion' => [
                                    'era' => 'Hiện đại 2026',
                                    'place' => 'Phòng học Việt Nam tường kem, cửa sổ sơn xanh lá',
                                    'people' => 'Rô Nan Đô và Leo Mes Si mặc đồng phục học sinh',
                                    'costume' => 'Áo sơ mi trắng đồng phục có bảng tên LỚP DỊU',
                                    'architecture' => 'Bàn gỗ vàng, bảng đen, cửa sổ song sắt xanh',
                                    'signage_text' => 'Rô Nan Đô - LỚP DỊU, Leo Mes Si - LỚP DỊU',
                                    'life_details' => 'Ánh nắng xuyên qua tán cây, tiếng bàn ghế gỗ va chạm',
                                    'negative_prompt' => 'deformed hands, extra fingers, mismatched outfit, blurry',
                                ],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/projects/{$project->id}/story/generate-from-idea", [
            'idea' => 'Ronaldo và Messi mặc đồng phục học sinh Việt Nam tranh luận ai xứng đáng Quả bóng vàng',
            'target_seconds' => 60,
        ])->assertOk()
            ->assertJsonPath('data.chapter_title', 'Tranh luận Quả bóng vàng')
            ->assertJsonPath('data.context_saved', true)
            ->assertJsonPath('data.quota.used_ai_chats', 1);

        $this->assertSame(1, (int) $quota->fresh()->used_ai_chats);
        $this->assertDatabaseHas('project_contexts', [
            'project_id' => $project->id,
            'source' => 'ai',
            'signage_text' => 'Rô Nan Đô - LỚP DỊU, Leo Mes Si - LỚP DỊU',
        ]);
    }
}

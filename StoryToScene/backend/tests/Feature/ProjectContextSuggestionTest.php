<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Event;
use App\Models\Plan;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectContextSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private function createProjectOwner(int $usedAiChats = 0): array
    {
        $this->seed(PlanSeeder::class);

        $plan = Plan::where('code', 'free')->firstOrFail();
        $user = User::factory()->create();
        $quota = UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => $usedAiChats,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Cinematic Realism',
            'style_prompt' => 'cinematic lighting',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Drama',
            'narration_prompt' => 'dramatic narration',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Đêm Mưa Phố Cổ',
            'genre' => 'Tâm lý',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'status' => 'draft',
        ]);

        return [$user, $project, $quota, $plan];
    }

    public function test_suggest_context_uses_story_and_events_and_consumes_one_chat_turn(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        [$user, $project, $quota, $plan] = $this->createProjectOwner(usedAiChats: 2);

        $chapter = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'title' => 'Chương 1: Quán phở đêm',
            'summary' => 'Minh đứng trú mưa trước tiệm phở cũ ở Hà Nội đầu những năm 2000.',
            'content' => 'Mưa tháng Mười rơi nặng hạt trên mái ngói thâm nâu phố Hàng Bạc. Minh mặc áo khoác kaki sờn vai, đứng cạnh chiếc xe đạp Thống Nhất.',
            'word_count' => 28,
        ]);

        Event::create([
            'chapter_id' => $chapter->id,
            'event_order' => 1,
            'description' => 'Minh trú mưa bên hiên quán phở đèn vàng, tay nắm chặt bức thư cũ.',
            'location_setting' => 'Phố cổ Hà Nội buổi đêm mưa',
            'characters_json' => ['Minh', 'Bà chủ quán'],
            'hook_level' => 'high',
            'estimated_seconds' => 10,
        ]);

        $aiPayload = [
            'era' => 'Đầu thập niên 2000',
            'place' => 'Phố cổ Hà Nội, đêm mưa tháng Mười',
            'people' => 'Người Việt Nam; chàng trai trẻ dáng gầy, nét trầm tư và bà chủ quán lớn tuổi',
            'costume' => 'Áo khoác kaki sờn vai, quần vải tối màu, tạp dề vải thô',
            'architecture' => 'Nhà ống mái ngói thâm nâu, cửa gỗ cũ, vỉa hè lát gạch ẩm ướt',
            'signage_text' => 'Biển hiệu tiếng Việt sơn tay cũ ("Phở Bò")',
            'life_details' => 'Nồi nước dùng bốc khói, xe đạp Thống Nhất, đèn sợi đốt vàng ấm',
            'negative_prompt' => 'modern skyscrapers, smartphones, Japanese or Chinese signage, deformed hands, extra fingers, distorted face, watermark, text, blurry',
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode($aiPayload, JSON_UNESCAPED_UNICODE)],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $res = $this->postJson("/api/v1/projects/{$project->id}/context/suggest");

        $res->assertOk()
            ->assertJsonPath('data.era', $aiPayload['era'])
            ->assertJsonPath('data.place', $aiPayload['place'])
            ->assertJsonPath('data.negative_prompt', $aiPayload['negative_prompt'])
            ->assertJsonPath('data.source', 'ai')
            ->assertJsonPath('quota.used_ai_chats', 3)
            ->assertJsonPath('quota.remaining_ai_chats', $plan->daily_ai_chats_limit - 3);

        $this->assertDatabaseHas('project_contexts', [
            'project_id' => $project->id,
            'era' => $aiPayload['era'],
            'source' => 'ai',
        ]);

        $quota->refresh();
        $this->assertSame(3, $quota->used_ai_chats);

        $this->assertDatabaseHas('usage_logs', [
            'user_id' => $user->id,
            'project_id' => $project->id,
            'resource_type' => 'ai_chat',
            'amount' => 1,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'project_id' => $project->id,
            'action' => 'SUGGEST_PROJECT_CONTEXT',
        ]);
    }

    public function test_suggest_context_rejects_when_project_has_no_story_content(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        [$user, $project, $quota] = $this->createProjectOwner(usedAiChats: 1);

        Http::fake();
        Sanctum::actingAs($user);

        $res = $this->postJson("/api/v1/projects/{$project->id}/context/suggest");

        $res->assertStatus(422)
            ->assertJsonPath('code', 'context_suggest_error');

        Http::assertNothingSent();
        $quota->refresh();
        $this->assertSame(1, $quota->used_ai_chats);
    }

    public function test_suggest_context_rejects_when_daily_chat_quota_is_exhausted(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        [$user, $project, $quota, $plan] = $this->createProjectOwner();
        $quota->update(['used_ai_chats' => $plan->daily_ai_chats_limit]);

        Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'title' => 'Chương 1',
            'content' => 'Một câu chuyện ngắn lấy bối cảnh làng quê Bắc Bộ.',
            'word_count' => 11,
        ]);

        Http::fake();
        Sanctum::actingAs($user);

        $res = $this->postJson("/api/v1/projects/{$project->id}/context/suggest");

        $res->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');

        Http::assertNothingSent();
    }

    public function test_suggest_context_forbids_other_users(): void
    {
        [$owner, $project] = $this->createProjectOwner();
        $otherUser = User::factory()->create();

        Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'title' => 'Chương 1',
            'content' => 'Nội dung truyện thử nghiệm.',
            'word_count' => 5,
        ]);

        Sanctum::actingAs($otherUser);

        $res = $this->postJson("/api/v1/projects/{$project->id}/context/suggest");

        $res->assertStatus(403);
    }
}

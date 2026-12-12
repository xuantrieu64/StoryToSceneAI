<?php

namespace Tests\Feature;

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

class ScriptAssistantTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlan(int $dailyLimit = 2): Plan
    {
        return Plan::create([
            'code' => 'free',
            'name' => 'Miễn phí',
            'price_vnd' => 0,
            'duration_days' => 0,
            'max_active_projects' => 1,
            'max_story_words' => 10000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => $dailyLimit,
            'daily_std_images_limit' => 5,
            'daily_prem_images_limit' => 0,
            'voice_chars_per_cycle' => 0,
            'is_active' => true,
        ]);
    }

    private function createProjectFor(User $user): Project
    {
        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban cinema style',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Emotional',
            'narration_prompt' => 'emotional narration',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Lá Thư Không Tên',
            'genre' => 'Tâm lý',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
    }

    public function test_chat_with_gemini_persists_3_tabs_and_deducts_daily_quota(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-3.5-flash-lite']);

        $plan = $this->seedPlan(1);
        $user = User::factory()->create();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $project = $this->createProjectFor($user);
        Sanctum::actingAs($user);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'reply' => 'Tôi đã tạo khung truyện, chiến lược chuyển thể và kịch bản Tập 1.',
                                        'outline' => [
                                            'logline' => 'Một lá thư không tên dẫn Linh tới bến xe cuối đường.',
                                            'episodes' => [
                                                [
                                                    'episode_number' => 1,
                                                    'title' => 'Lá thư không tên',
                                                    'plot_twist' => 'Lá thư rơi ra từ cuốn thơ cũ',
                                                    'cliffhanger' => 'Linh bước vào mưa, đồng hồ chỉ 8:50',
                                                ],
                                            ],
                                        ],
                                        'strategy' => [
                                            'target_episode_count' => 3,
                                            'episode_min_seconds' => 60,
                                            'episode_max_seconds' => 75,
                                            'pacing' => 'Mở bằng tiếng mưa và đèn vàng.',
                                            'narrative_voice' => 'Lời dẫn ngắn của Linh, thoại ít.',
                                            'retained_elements' => 'Lá thư, cuốn thơ Xuân Diệu, chiếc hộp thiếc.',
                                        ],
                                        'scripts' => [
                                            [
                                                'episode_number' => 1,
                                                'title' => 'Lá thư không tên',
                                                'scenes' => [
                                                    [
                                                        'scene_order' => 1,
                                                        'title' => 'Tiệm sách cũ · Đêm mưa',
                                                        'lines' => [
                                                            ['line_type' => 'action', 'content' => 'Mưa trắng mặt phố.'],
                                                            ['line_type' => 'dialogue', 'speaker_name' => 'Linh', 'delivery' => 'khẽ', 'content' => 'Chín giờ tối nay, bến xe buýt cuối đường.'],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->postJson("/api/v1/projects/{$project->id}/script-assistant/messages", [
            'message' => 'Hãy tạo khung truyện và kịch bản tập 1',
        ])->assertOk()
            ->assertJsonPath('data.outline.logline', 'Một lá thư không tên dẫn Linh tới bến xe cuối đường.')
            ->assertJsonPath('data.outline.episodes.0.title', 'Lá thư không tên')
            ->assertJsonPath('data.strategy.target_episode_count', 3)
            ->assertJsonPath('data.scripts.0.episode', 1)
            ->assertJsonPath('data.quota.used_ai_chats', 1)
            ->assertJsonPath('data.quota.remaining_ai_chats', 0);

        // Lượt thứ 2 bị chặn vì daily_ai_chats_limit = 1
        $this->postJson("/api/v1/projects/{$project->id}/script-assistant/messages", [
            'message' => 'Viết tiếp tập 2',
        ])->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoryboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_storyboard_update_shot_and_chat_with_director(): void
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
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban cinema',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Đêm Mưa',
            'genre' => 'Tâm lý',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);

        $linh = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Linh',
            'description' => 'Nữ 22 tuổi, áo dài trắng',
        ]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Lá thư không tên',
        ]);

        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
            'total_char_count' => 100,
            'created_by' => $user->id,
        ]);
        $episode->update(['active_script_version_id' => $version->id]);

        $scene = Scene::create([
            'script_version_id' => $version->id,
            'scene_order' => 1,
            'title' => 'Tiệm sách cũ · Đêm mưa',
        ]);

        ScriptLine::create([
            'scene_id' => $scene->id,
            'line_order' => 1,
            'line_type' => 'action',
            'content' => 'Mưa trắng mặt phố.',
        ]);

        ScriptLine::create([
            'scene_id' => $scene->id,
            'line_order' => 2,
            'line_type' => 'dialogue',
            'speaker_name' => 'Linh',
            'delivery' => 'khẽ',
            'content' => 'Đừng đến muộn.',
        ]);

        Sanctum::actingAs($user);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'reply' => 'Đã lập xong bảng phân cảnh Tập 1 gồm 2 cú máy.',
                                'director_plan_json' => [
                                    'overview' => 'Tông vàng ấm tương phản mưa lạnh.',
                                ],
                                'shots' => [
                                    [
                                        'scene_order' => 1,
                                        'description' => 'Toàn cảnh tiệm sách dưới cơn mưa đêm.',
                                        'visual_prompt' => 'Wide shot of old bookstore at rainy night',
                                        'motion_prompt' => 'Raindrops streak down the glass window, smooth slow horizontal pan',
                                        'shot_size' => 'Toàn cảnh',
                                        'camera_movement' => 'Lia máy',
                                        'dialogue_kind' => null,
                                        'speaker_name' => null,
                                        'dialogue_text' => null,
                                        'sound_fx_description' => 'Tiếng mưa rơi',
                                        'duration_seconds' => 4,
                                        'character_names' => [],
                                    ],
                                    [
                                        'scene_order' => 1,
                                        'description' => 'Linh khẽ nói bên quầy sách.',
                                        'visual_prompt' => 'Close up of Linh speaking softly',
                                        'motion_prompt' => 'Linh turns slightly toward camera, static locked-off shot',
                                        'shot_size' => 'Cận cảnh',
                                        'camera_movement' => 'Đứng yên',
                                        'dialogue_kind' => 'dialogue',
                                        'speaker_name' => 'Linh',
                                        'dialogue_text' => 'Đừng đến muộn.',
                                        'delivery' => 'khẽ',
                                        'sound_fx_description' => 'Thoại rõ, tiếng mưa nhỏ',
                                        'duration_seconds' => 3,
                                        'character_names' => ['Linh'],
                                    ],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'reply' => 'Đã đổi cú máy 1 sang Viễn cảnh.',
                                'shot_updates' => [
                                    [
                                        'shot_number' => 1,
                                        'shot_size' => 'Viễn cảnh',
                                        'duration_seconds' => 5,
                                    ],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200),
        ]);

        // 1. Generate storyboard
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/generate")
            ->assertOk()
            ->assertJsonPath('data.storyboard.total_scenes', 1)
            ->assertJsonPath('data.storyboard.total_shots', 2)
            ->assertJsonPath('data.storyboard.total_duration_seconds', 7)
            ->assertJsonPath('data.storyboard.shots.0.motion_prompt', 'Raindrops streak down the glass window, smooth slow horizontal pan')
            ->assertJsonPath('data.storyboard.shots.1.speaker_asset_id', (string) $linh->id)
            ->assertJsonPath('data.quota.used_ai_chats', 1);

        // 2. Manual shot update
        $this->patchJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/shots/2", [
            'camera_movement' => 'Đẩy chậm vào',
            'duration_seconds' => 6,
        ])->assertOk()
            ->assertJsonPath('data.total_duration_seconds', 10)
            ->assertJsonPath('data.shots.1.camera_movement', 'Đẩy chậm vào');

        // 3. Director chat update
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/chat", [
            'message' => 'Đổi cú máy 1 sang Viễn cảnh và 5 giây',
        ])->assertOk()
            ->assertJsonPath('data.episodes.0.storyboard.shots.0.shot_size', 'Viễn cảnh')
            ->assertJsonPath('data.episodes.0.storyboard.total_duration_seconds', 11)
            ->assertJsonPath('data.quota.used_ai_chats', 2);
    }

    public function test_storyboard_auto_retries_and_falls_back_on_503_and_respects_user_selected_model(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.1-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.1-flash-lite', 'gemini-3.5-flash-lite', 'gemini-3.6-flash'],
        ]);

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
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $vs = VisualStyle::create(['name' => 'Cinema', 'style_prompt' => 'cinema', 'sort_order' => 1, 'is_active' => true]);
        $ss = StorytellingStyle::create(['name' => 'Story', 'narration_prompt' => 'story', 'sort_order' => 1, 'is_active' => true]);
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Chuyến Tàu Cuối Cùng',
            'genre' => 'Bí ẩn',
            'visual_style_id' => $vs->id,
            'storytelling_style_id' => $ss->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
        $episode = Episode::create(['project_id' => $project->id, 'episode_number' => 1, 'title' => 'Tập 1']);
        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
            'total_char_count' => 80,
            'created_by' => $user->id,
        ]);
        $episode->update(['active_script_version_id' => $version->id]);
        $scene = Scene::create(['script_version_id' => $version->id, 'scene_order' => 1, 'title' => 'Sân ga · Đêm']);
        ScriptLine::create(['scene_id' => $scene->id, 'line_order' => 1, 'line_type' => 'action', 'content' => 'Tàu dừng dưới mưa.']);

        Sanctum::actingAs($user);

        // Primary 3.1 returns 503 twice (initial + quick retry), fallback 3.5 succeeds -> HTTP 200!
        Http::fake([
            'https://generativelanguage.googleapis.com/*/models/gemini-3.1-flash-lite:generateContent*' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
            'https://generativelanguage.googleapis.com/*/models/gemini-3.5-flash-lite:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'reply' => 'Đã lập xong phân cảnh bằng model dự phòng.',
                            'director_plan_json' => ['camera_strategy' => 'Wide then close'],
                            'shots' => [[
                                'scene_order' => 1,
                                'shot_size' => 'Toàn cảnh',
                                'camera_movement' => 'Đẩy chậm vào',
                                'description' => 'Đoàn tàu dừng lại giữa sân ga vắng.',
                                'visual_prompt' => 'Train at misty platform',
                                'motion_prompt' => 'Steam drifts slowly, slow dolly in',
                                'duration_seconds' => 4,
                            ]],
                        ]),
                    ]]],
                ]],
            ], 200),
            'https://generativelanguage.googleapis.com/*/models/gemini-3.6-flash:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'reply' => 'Đã lập lại bằng Gemini 3.6 Flash.',
                            'director_plan_json' => ['camera_strategy' => 'Cinematic close'],
                            'shots' => [[
                                'scene_order' => 1,
                                'shot_size' => 'Cận cảnh',
                                'camera_movement' => 'Đứng yên',
                                'description' => 'Ánh đèn hắt lên ô cửa sổ tàu.',
                                'visual_prompt' => 'Window reflection closeup',
                                'motion_prompt' => 'Rain streaks gently across glass',
                                'duration_seconds' => 4,
                            ]],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        // Fallback test
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/generate")
            ->assertOk()
            ->assertJsonPath('data.used_model', 'gemini-3.5-flash-lite')
            ->assertJsonPath('data.storyboard.total_shots', 1);

        // User-selected model override test
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/generate", [
            'model_code' => 'gemini-3.6-flash',
        ])->assertOk()
            ->assertJsonPath('data.used_model', 'gemini-3.6-flash')
            ->assertJsonPath('data.storyboard.shots.0.shot_size', 'Cận cảnh');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Chapter;
use App\Models\CreditWallet;
use App\Models\Episode;
use App\Models\FinalVideoRender;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectAssetImage;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\ShotAudio;
use App\Models\ShotImageVariant;
use App\Models\ShotVideoVariant;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
use App\Models\TtsVoice;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Models\VisualStyle;
use App\Services\Auth\OtpService;
use App\Services\Auth\TokenService;
use Database\Seeders\AiCatalogSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CriticalBugRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlanSeeder::class, AiCatalogSeeder::class]);
        Mail::fake();
    }

    public function test_bug1_2fa_challenge_token_is_blocked_everywhere_except_2fa_challenge_endpoints(): void
    {
        $user = User::factory()->create([
            'email' => 'twofa-user@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('abcd-efgh')],
        ]);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'twofa-user@example.com',
            'password' => 'Password123!',
            'remember' => false,
        ])->assertStatus(202)
            ->assertJsonPath('requires_2fa', true);

        $challengeToken = (string) $loginRes->json('challenge_token');
        $this->assertNotEmpty($challengeToken);

        $headers = ['Authorization' => "Bearer {$challengeToken}"];

        // Challenge token MUST be rejected across all authenticated user & admin routes
        $this->withHeaders($headers)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withHeaders($headers)->postJson('/api/v1/auth/heartbeat')->assertUnauthorized();
        $this->withHeaders($headers)->postJson('/api/v1/auth/2fa/disable/request', ['password' => 'Password123!'])->assertUnauthorized();
        $this->withHeaders($headers)->postJson('/api/v1/auth/2fa/enable/request', ['password' => 'Password123!'])->assertUnauthorized();
        $this->withHeaders($headers)->postJson('/api/v1/auth/2fa/recovery-codes/regenerate', ['password' => 'Password123!'])->assertUnauthorized();
        $this->withHeaders($headers)->getJson('/api/v1/projects')->assertUnauthorized();
        $this->withHeaders($headers)->getJson('/api/v1/subscriptions/orders')->assertUnauthorized();
        $this->withHeaders($headers)->getJson('/api/v1/video-models')->assertUnauthorized();
        $this->withHeaders($headers)->getJson('/api/auth/me')->assertUnauthorized();
        $this->withHeaders($headers)->getJson('/api/admin/users')->assertUnauthorized();

        // Resend is allowed for challenge_token (after 60s OTP cooldown)
        $this->travel(65)->seconds();
        $this->withHeaders($headers)->postJson('/api/v1/auth/2fa/resend')->assertStatus(202);

        // Verify with recovery code exchanges challenge token for full access token
        $verifyRes = $this->withHeaders($headers)
            ->postJson('/api/v1/auth/2fa/verify', ['recovery_code' => 'abcd-efgh'])
            ->assertOk();

        $fullToken = (string) $verifyRes->json('token');
        $this->assertNotEmpty($fullToken);

        // Old challenge token must now be revoked, and full token works everywhere
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->postJson('/api/v1/auth/2fa/resend')->assertUnauthorized();
        $this->withHeaders(['Authorization' => "Bearer {$fullToken}"])->getJson('/api/v1/me')->assertOk();
        $this->withHeaders(['Authorization' => "Bearer {$fullToken}"])->getJson('/api/admin/users')->assertOk();
    }

    public function test_bug2_admin_login_enforces_admin_role_email_verification_and_2fa(): void
    {
        // Regular user cannot log into /api/auth/login
        User::factory()->create([
            'email' => 'regular@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'regular@example.com',
            'password' => 'Password123!',
        ])->assertForbidden();

        // Unverified admin cannot log into /api/auth/login
        User::factory()->create([
            'email' => 'unverified-admin@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => null,
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'unverified-admin@example.com',
            'password' => 'Password123!',
        ])->assertForbidden();

        // 2FA-enabled admin receives 202 challenge_token instead of full token
        User::factory()->create([
            'email' => 'admin2fa@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('code-1111')],
        ]);

        $challengeRes = $this->postJson('/api/auth/login', [
            'email' => 'admin2fa@example.com',
            'password' => 'Password123!',
        ])->assertStatus(202)
            ->assertJsonPath('requires_2fa', true);

        $challengeToken = (string) $challengeRes->json('challenge_token');
        $this->withHeaders(['Authorization' => "Bearer {$challengeToken}"])
            ->getJson('/api/admin/users')
            ->assertUnauthorized();

        $verifiedRes = $this->withHeaders(['Authorization' => "Bearer {$challengeToken}"])
            ->postJson('/api/auth/2fa/verify', ['recovery_code' => 'code-1111'])
            ->assertOk()
            ->assertJsonPath('user.is_admin', true);

        $adminToken = (string) $verifiedRes->json('token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
            ->getJson('/api/admin/users')
            ->assertOk();
    }

    public function test_bug5_script_editor_endpoints_persist_structured_blocks_and_content(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $project = $this->createProjectFor($user);
        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập mở đầu',
        ]);

        Sanctum::actingAs($user);

        $blocks = [
            ['id' => 'b1', 'type' => 'scene', 'text' => 'Quán cà phê · Đêm mưa'],
            ['id' => 'b2', 'type' => 'action', 'text' => 'Minh ngồi lặng bên cửa sổ.'],
            ['id' => 'b3', 'type' => 'dialogue', 'character' => 'Minh', 'text' => 'Cậu đến rồi sao?'],
            ['id' => 'b4', 'type' => 'transition', 'text' => 'CẮT SANG:'],
        ];

        $this->putJson("/api/v1/projects/{$project->id}/scripts/{$episode->id}", [
            'title' => 'Tập mở đầu (Đã sửa)',
            'blocks' => $blocks,
            'content' => "Cảnh 1. Quán cà phê · Đêm mưa\nMinh ngồi lặng bên cửa sổ.\nMinh: Cậu đến rồi sao?\nCẮT SANG:",
        ])->assertOk()
            ->assertJsonPath('data.title', 'Tập mở đầu (Đã sửa)')
            ->assertJsonPath('data.blocks.0.type', 'scene')
            ->assertJsonPath('data.blocks.2.character', 'Minh')
            ->assertJsonPath('data.blocks.3.type', 'transition');

        // Returning to scripts list preserves the saved blocks & content instead of overwriting local edits
        $this->getJson("/api/v1/projects/{$project->id}/scripts")
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Tập mở đầu (Đã sửa)')
            ->assertJsonPath('data.0.blocks.3.type', 'transition')
            ->assertJsonPath('data.0.blocks.2.text', 'Cậu đến rồi sao?');

        $this->getJson("/api/v1/projects/{$project->id}/scripts/{$episode->id}")
            ->assertOk()
            ->assertJsonPath('data.blocks.1.text', 'Minh ngồi lặng bên cửa sổ.');
    }

    public function test_bug6_final_video_assembly_reads_audio_duration_seconds_correctly(): void
    {
        Queue::fake();
        Storage::fake('public');
        config(['services.json2video.key' => 'test-j2v-key']);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $project = $this->createProjectFor($user);
        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
        ]);
        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'manual',
            'created_by' => $user->id,
        ]);
        $scene = Scene::create([
            'script_version_id' => $version->id,
            'scene_order' => 1,
            'title' => 'Cảnh 1',
        ]);
        $storyboard = Storyboard::create([
            'episode_id' => $episode->id,
            'script_version_id' => $version->id,
            'total_scenes' => 1,
            'total_shots' => 1,
            'total_duration_seconds' => 3.0,
        ]);
        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Thoại dài',
            'dialogue_kind' => 'dialogue',
            'speaker_name' => 'Minh',
            'dialogue_text' => 'Một câu thoại rất dài để kiểm tra audio_duration_seconds.',
            'duration_seconds' => 3.0,
        ]);
        $img = ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => 'https://example.com/frame.png',
            'cloudinary_public_id' => 'demo/frame',
            'prompt_used' => 'frame',
            'tier' => 'standard',
        ]);
        $voice = TtsVoice::create([
            'provider_voice_id' => 'resona-1',
            'label' => 'Nam',
            'gender' => 'male',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $audio = ShotAudio::create([
            'shot_id' => $shot->id,
            'audio_url' => 'https://example.com/voice.mp3',
            'cloudinary_public_id' => 'demo/voice',
            'tts_voice_id' => $voice->id,
            'speed_rate' => 'normal',
            'source_text_hash' => hash('sha256', 'test'),
            'char_count' => 50,
            'audio_duration_seconds' => 9.50,
        ]);
        $shot->update(['active_image_variant_id' => $img->id, 'active_audio_id' => $audio->id]);

        Sanctum::actingAs($user);

        $res = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/video/export", [
            'aspect' => '16:9',
            'resolution' => '720p',
            'quality' => 'standard',
        ])->assertStatus(202);

        $render = FinalVideoRender::findOrFail($res->json('data.id'));
        $sceneDuration = (float) ($render->manifest_json['movie']['scenes'][0]['duration'] ?? 0);

        // Must extend beyond shot base 3.0s to fit 9.5s audio + 0.35s tail = 9.85s
        $this->assertEqualsWithDelta(9.85, $sceneDuration, 0.01);
        $this->assertEqualsWithDelta(9.85, (float) $render->total_duration_seconds, 0.01);
    }

    public function test_bug7_mysql_fk_cascades_succeed_for_character_delete_storyboard_regen_and_episode_delete(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);
        Storage::fake('public');

        $user = User::factory()->create(['email_verified_at' => now()]);
        $freePlan = Plan::where('code', 'free')->firstOrFail();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $freePlan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_ai_chats' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $project = $this->createProjectFor($user);

        $hero = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Minh',
            'description' => 'Nhân vật chính',
        ]);
        $heroImg = ProjectAssetImage::create([
            'asset_id' => $hero->id,
            'version_number' => 1,
            'image_url' => 'https://example.com/minh.png',
            'cloudinary_public_id' => 'local/minh.png',
            'prompt_used' => 'Minh',
            'tier' => 'standard',
        ]);
        $hero->update(['approved_image_id' => $heroImg->id]);

        $location = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'location',
            'name' => 'Quán cũ',
            'description' => 'Quán gỗ',
        ]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
        ]);
        $chapter = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'title' => 'Chương 1',
            'content' => 'Nội dung',
            'episode_id' => $episode->id,
        ]);
        $conv = AiConversation::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'assistant_type' => 'director',
            'episode_id' => $episode->id,
        ]);

        $v1 = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'manual',
            'created_by' => $user->id,
        ]);
        $v2 = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 2,
            'source' => 'manual',
            'restored_from_version_id' => $v1->id,
            'created_by' => $user->id,
        ]);
        $episode->update(['active_script_version_id' => $v2->id]);

        $scene = Scene::create([
            'script_version_id' => $v2->id,
            'scene_order' => 1,
            'title' => 'Cảnh 1',
            'location_asset_id' => $location->id,
        ]);
        ScriptLine::create([
            'scene_id' => $scene->id,
            'line_order' => 1,
            'line_type' => 'dialogue',
            'speaker_name' => 'Minh',
            'content' => 'Xin chào.',
        ]);

        $storyboard = Storyboard::create([
            'episode_id' => $episode->id,
            'script_version_id' => $v2->id,
            'total_scenes' => 1,
            'total_shots' => 1,
            'total_duration_seconds' => 4.0,
        ]);
        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Cú máy 1',
            'speaker_asset_id' => $hero->id,
            'duration_seconds' => 4.0,
        ]);
        $shot->assets()->attach([$hero->id, $location->id]);

        $imgVar = ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => 'https://example.com/s1.png',
            'cloudinary_public_id' => 'demo/s1',
            'prompt_used' => 's1',
            'tier' => 'standard',
        ]);
        $vidVar = ShotVideoVariant::create([
            'shot_id' => $shot->id,
            'source_image_variant_id' => $imgVar->id,
            'video_url' => 'https://example.com/s1.mp4',
            'cloudinary_public_id' => 'demo/v1',
            'duration_seconds' => 4.0,
        ]);
        $voice = TtsVoice::create([
            'provider_voice_id' => 'v1',
            'label' => 'Nam',
            'gender' => 'male',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $audio = ShotAudio::create([
            'shot_id' => $shot->id,
            'audio_url' => 'https://example.com/a1.mp3',
            'cloudinary_public_id' => 'demo/a1',
            'tts_voice_id' => $voice->id,
            'speed_rate' => 'normal',
            'source_text_hash' => hash('sha256', 'a1'),
            'char_count' => 8,
            'audio_duration_seconds' => 3.0,
        ]);
        $shot->update([
            'active_image_variant_id' => $imgVar->id,
            'active_video_variant_id' => $vidVar->id,
            'active_audio_id' => $audio->id,
        ]);
        FinalVideoRender::create([
            'user_id' => $user->id,
            'storyboard_id' => $storyboard->id,
            'manifest_json' => ['scenes' => []],
            'render_status' => 'COMPLETED',
        ]);

        Sanctum::actingAs($user);

        // 7A. Deleting characters / assets referenced by shot_assets, speaker_asset_id, location_asset_id works cleanly
        $this->deleteJson("/api/v1/projects/{$project->id}/characters/{$hero->id}")->assertOk();
        $this->assertNull($shot->fresh()->speaker_asset_id);

        $this->deleteJson("/api/v1/projects/{$project->id}/characters/{$location->id}")->assertOk();
        $this->assertNull($scene->fresh()->location_asset_id);

        // 7B. Regenerating storyboard removes old variants/audios/shots cleanly without FK error
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'reply' => 'OK',
                            'director_plan_json' => ['overview' => 'Plan'],
                            'shots' => [[
                                'scene_order' => 1,
                                'description' => 'Shot mới',
                                'visual_prompt' => 'New shot frame',
                                'motion_prompt' => 'Slow dolly in',
                                'shot_size' => 'Trung cảnh',
                                'camera_movement' => 'Đẩy chậm vào',
                                'duration_seconds' => 4,
                                'character_names' => [],
                            ]],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/generate")
            ->assertOk();

        // 7C. Deleting episode removes storyboard, final renders, circular refs, chapter/conv links, versions cleanly
        $this->deleteJson("/api/v1/projects/{$project->id}/scripts/{$episode->id}")->assertOk();
        $this->assertDatabaseMissing('episodes', ['id' => $episode->id]);
        $this->assertNull($chapter->fresh()->episode_id);
        $this->assertNull($conv->fresh()->episode_id);
    }

    public function test_bug8_admin_assigning_paid_plan_after_expired_subscription_does_not_downgrade(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);

        $freePlan = Plan::where('code', 'free')->firstOrFail();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        $target = User::factory()->create([
            'full_name' => 'Old Subscriber',
            'email' => 'oldsub@example.com',
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);
        UserQuota::create([
            'user_id' => $target->id,
            'current_plan_id' => $freePlan->id,
            'cycle_start_date' => now()->subDays(10)->toDateString(),
            'cycle_end_date' => now()->addDays(20)->toDateString(),
            'last_daily_reset' => now()->toDateString(),
        ]);
        CreditWallet::create(['user_id' => $target->id, 'plan_credits' => 0, 'usable_credits' => 0]);

        // Historical expired paid subscription
        UserSubscription::create([
            'order_code' => 'STSOLD001',
            'user_id' => $target->id,
            'plan_id' => $proPlan->id,
            'amount_paid' => $proPlan->price_vnd,
            'received_amount' => $proPlan->price_vnd,
            'payment_method' => 'vietqr',
            'payment_status' => UserSubscription::STATUS_PAID,
            'start_date' => now()->subDays(40),
            'end_date' => now()->subDays(10),
        ]);

        Sanctum::actingAs($admin);

        // Admin upgrades user to Pro plan
        $this->putJson("/api/admin/users/{$target->id}", [
            'full_name' => 'Old Subscriber',
            'email' => 'oldsub@example.com',
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
            'email_verified' => true,
            'plan_id' => $proPlan->id,
        ])->assertOk()
            ->assertJsonPath('data.plan.code', 'pro');

        // Switch acting user to $target and call /api/v1/me: MUST remain Pro with plan_credits intact!
        Sanctum::actingAs($target);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'pro')
            ->assertJsonPath('user.active_subscription.plan_code', 'pro');

        // Now admin downgrades user back to Free -> expires admin_grant subscription & stays Free
        Sanctum::actingAs($admin);
        $this->putJson("/api/admin/users/{$target->id}", [
            'full_name' => 'Old Subscriber',
            'email' => 'oldsub@example.com',
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
            'email_verified' => true,
            'plan_id' => $freePlan->id,
        ])->assertOk();

        Sanctum::actingAs($target);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'free')
            ->assertJsonPath('user.active_subscription', null);
    }

    private function createProjectFor(User $user): Project
    {
        $visualStyle = VisualStyle::firstOrCreate(
            ['name' => 'Cinema Test'],
            ['style_prompt' => 'cinematic', 'sort_order' => 1, 'is_active' => true]
        );
        $storyStyle = StorytellingStyle::firstOrCreate(
            ['name' => 'Drama Test'],
            ['narration_prompt' => 'dramatic', 'sort_order' => 1, 'is_active' => true]
        );

        return Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Dự án Test',
            'genre' => 'Tâm lý',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storyStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
    }
}

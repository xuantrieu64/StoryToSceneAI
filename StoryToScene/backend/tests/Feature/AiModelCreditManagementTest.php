<?php

namespace Tests\Feature;

use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditPackage;
use App\Models\CreditReservation;
use App\Models\CreditWallet;
use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectContext;
use App\Models\Scene;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\ShotImageVariant;
use App\Models\ShotVideoVariant;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
use App\Models\SystemSetting;
use App\Models\TtsVoice;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use App\Services\Ai\PricingService;
use App\Services\Plan\PlanService;
use Database\Seeders\AiCatalogSeeder;
use Database\Seeders\CreditPackageSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiModelCreditManagementTest extends TestCase
{
    use RefreshDatabase;

    private function seedEnvironment(int $planCredits = 500): array
    {
        $this->seed([
            SystemSettingSeeder::class,
            PlanSeeder::class,
            CreditPackageSeeder::class,
            AiCatalogSeeder::class,
        ]);

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.cloudflare.account_id' => 'test-cf-account',
            'services.cloudflare.api_token' => 'test-cf-token',
            'services.image.provider' => 'cloudflare',
            'services.kie.key' => 'test-kie-key',
            'services.resona.base_url' => 'https://resona.live',
            'services.resona.api_key' => 'test-resona-key',
            'services.json2video.key' => 'test-j2v-key',
            'services.vietqr.bank_id' => 'MB',
            'services.vietqr.account_no' => '0123456789',
            'services.vietqr.webhook_api_key' => 'test-webhook-key',
            'cloudinary.url' => '',
        ]);

        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);

        $plan = Plan::where('code', 'pro')->firstOrFail();
        $user = User::factory()->create([
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);

        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'last_daily_reset' => now()->toDateString(),
        ]);

        $wallet = CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => $planCredits,
            'usable_credits' => 0,
        ]);

        $vs = VisualStyle::create(['name' => 'Cinema', 'style_prompt' => 'cinema', 'sort_order' => 1, 'is_active' => true]);
        $ss = StorytellingStyle::create(['name' => 'Drama', 'narration_prompt' => 'drama', 'sort_order' => 1, 'is_active' => true]);

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Tấm Cám',
            'genre' => 'Cổ tích',
            'visual_style_id' => $vs->id,
            'storytelling_style_id' => $ss->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);

        $hero = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Tấm',
            'description' => 'Cô gái hiền hậu mặc áo tứ thân.',
        ]);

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
        $episode->update(['active_script_version_id' => $version->id]);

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
            'total_duration_seconds' => 4,
        ]);

        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Tấm nhìn xuống giếng.',
            'visual_prompt' => 'Tam looking into the well',
            'motion_prompt' => 'Subtle breeze moves hair',
            'shot_size' => 'Trung cảnh',
            'camera_movement' => 'Đẩy chậm vào',
            'dialogue_kind' => 'dialogue',
            'speaker_asset_id' => $hero->id,
            'speaker_name' => 'Tấm',
            'dialogue_text' => 'Bống ơi lên ăn cơm vàng cơm bạc nhà ta.',
            'duration_seconds' => 4,
        ]);
        $shot->assets()->attach($hero->id);

        TtsVoice::create([
            'provider_voice_id' => 'resona-vi-female-1',
            'label' => 'Mai Phương',
            'gender' => 'female',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return compact('admin', 'user', 'wallet', 'project', 'hero', 'episode', 'storyboard', 'shot');
    }

    public function test_checklist_1_kill_switch_blocks_all_ai_endpoints_with_503_and_preserves_credits(): void
    {
        $env = $this->seedEnvironment(200);
        Sanctum::actingAs($env['admin']);

        // Admin turns off app_ai_enabled
        $this->putJson('/api/admin/ai/settings', [
            'app_ai_enabled' => false,
            'maintenance_message' => 'Hệ thống AI đang bảo trì nâng cấp.',
        ])->assertOk()
            ->assertJsonPath('data.app_ai_enabled', false);

        Sanctum::actingAs($env['user']);

        $this->postJson("/api/v1/projects/{$env['project']->id}/script-assistant/messages", [
            'message' => 'Viết tập 1',
        ])->assertStatus(503)
            ->assertJsonPath('code', 'ai_service_unavailable')
            ->assertJsonPath('reason', 'maintenance');

        $this->postJson("/api/v1/projects/{$env['project']->id}/characters/{$env['hero']->id}/generate-image", [
            'tier' => 'standard',
        ])->assertStatus(503);

        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(503);

        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ])->assertStatus(503);

        $img = ShotImageVariant::create([
            'shot_id' => $env['shot']->id,
            'image_url' => 'https://example.com/frame.png',
            'cloudinary_public_id' => 'demo/frame',
            'prompt_used' => 'frame',
            'tier' => 'standard',
        ]);
        $env['shot']->update(['active_image_variant_id' => $img->id]);

        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'json2video-motion',
        ])->assertStatus(503);

        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/export")
            ->assertStatus(503);

        // Wallet credits untouched
        $this->assertSame(200, $env['wallet']->fresh()->availableCredits());
    }

    public function test_checklist_2_admin_no_code_model_creation_calculates_credits_from_provider_cost(): void
    {
        $env = $this->seedEnvironment();
        Sanctum::actingAs($env['admin']);

        // Only video tasks calculate Creative Credits; non-video (portrait, frame, tts, chat) stay 0 user Credits (Plan Quota)
        $portraitRes = $this->postJson('/api/admin/ai/models', [
            'task_type' => 'portrait',
            'driver_key' => 'cloudflare',
            'model_code' => '@cf/stabilityai/stable-diffusion-xl-base-1.0',
            'display_name' => 'SDXL Portrait',
            'provider_cost_vnd' => 400,
            'pricing_unit' => 'per_clip',
            'is_default_for_task' => false,
        ])->assertCreated()
            ->assertJsonPath('data.credits_per_unit', 0)
            ->assertJsonPath('data.task_type', 'portrait');

        $portraitModel = AiModel::findOrFail($portraitRes->json('data.id'));
        $portraitBreakdown = app(PricingService::class)->estimateBreakdown($portraitModel, 1);
        $this->assertSame(0, $portraitBreakdown['credits']);
        $this->assertSame(400.0, $portraitBreakdown['provider_cost_vnd']);

        // TTS uses Plan char quota -> 0 user Credits, exact provider cost preserved
        $ttsModel = AiModel::where('model_code', 'resona-tts-v2')->firstOrFail();
        $this->assertSame(0, app(PricingService::class)->estimateCredits($ttsModel, 450));
        $this->assertSame(40.5, app(PricingService::class)->estimateBreakdown($ttsModel, 450)['provider_cost_vnd']);

        // Video models calculate Creative Credits from provider_cost_vnd
        $videoRes = $this->postJson('/api/admin/ai/models', [
            'task_type' => 'video',
            'driver_key' => 'heygen',
            'model_code' => 'heygen-custom-test',
            'display_name' => 'HeyGen Custom',
            'provider_cost_vnd' => 400,
            'pricing_unit' => 'per_5s',
            'is_default_for_task' => false,
        ])->assertCreated()
            ->assertJsonPath('data.credits_per_unit', 45)
            ->assertJsonPath('data.task_type', 'video');

        $videoModel = AiModel::findOrFail($videoRes->json('data.id'));
        $this->assertSame(45, app(PricingService::class)->estimateCredits($videoModel, 5));
    }

    public function test_checklist_3_provider_budget_exhaustion_blocks_requests_with_503(): void
    {
        $env = $this->seedEnvironment(300);
        $kieProvider = AiProvider::where('provider_name', 'kie')->firstOrFail();

        Sanctum::actingAs($env['admin']);
        $this->putJson("/api/admin/ai/providers/{$kieProvider->id}", [
            'monthly_budget_vnd' => 100,
        ])->assertOk();

        // Simulate used budget already hitting 100đ
        $kieProvider->update(['used_budget_vnd' => 100]);

        Sanctum::actingAs($env['user']);
        $this->postJson("/api/v1/projects/{$env['project']->id}/characters/{$env['hero']->id}/generate-image", [
            'tier' => 'standard',
        ])->assertStatus(503)
            ->assertJsonPath('code', 'ai_service_unavailable')
            ->assertJsonPath('reason', 'low_credit');

        $this->assertSame('low_credit', $kieProvider->fresh()->health_status);
        $this->assertSame(300, $env['wallet']->fresh()->availableCredits());
    }

    public function test_checklist_4_5_7_unified_credit_reserve_commit_release_chat_0_credits_and_admin_usage(): void
    {
        $env = $this->seedEnvironment(200);

        Http::fake([
            // Gemini Script Chat
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['reply' => 'Đã cập nhật kịch bản.']),
                    ]]],
                ]],
            ], 200),
            // Kie Portrait (nano-banana-3 -> Plan image quota, 0 User Credits, cost 100đ)
            'https://api.kie.ai/api/v1/jobs/createTask' => Http::response(['code' => 200, 'data' => ['taskId' => 'kie-p-1']], 200),
            'https://api.kie.ai/api/v1/jobs/recordInfo*' => Http::response([
                'code' => 200,
                'data' => ['taskId' => 'kie-p-1', 'state' => 'success', 'resultJson' => json_encode(['resultUrls' => ['https://cdn.kie.ai/p1.png']])],
            ], 200),
            'https://cdn.kie.ai/p1.png' => Http::response('portrait-png', 200, ['Content-Type' => 'image/png']),
            // Cloudflare Frame (flux-1-schnell -> Plan image quota, 0 User Credits, cost 50đ): 1st succeeds, 2nd fails 500 for error log test
            'https://api.cloudflare.com/*' => Http::sequence()
                ->push(['result' => ['image' => base64_encode('frame-png')], 'success' => true], 200)
                ->push(['errors' => [['message' => 'Cloudflare model quota error']]], 500),
            // Resona TTS (resona-tts-v2 -> Plan char quota, 0 User Credits, cost 3.78đ)
            'https://resona.live/api/v2/text-to-speech' => Http::response(['request_id' => 'tts-1'], 200),
            'https://resona.live/api/v2/text-to-speech/tts-1' => Http::response([
                'status' => 'completed',
                'audio_urls' => ['https://resona.live/audio/tts-1.mp3'],
            ], 200),
            'https://resona.live/audio/tts-1.mp3' => Http::response(str_repeat("\xFF\xFB\x90\x00", 2000), 200, ['Content-Type' => 'audio/mpeg']),
            // HeyGen Video (heygen-v2 -> 10 Credits / 5s, cost 90đ): 1st fails on invalid model? No, simulate Stage 8a video credit charge!
            'https://api.heygen.com/v2/video/generate' => Http::response(['data' => ['video_id' => 'hg-c4-1']], 200),
            'https://api.heygen.com/v1/video_status.get*' => Http::response([
                'data' => ['status' => 'completed', 'video_url' => 'https://cdn.heygen.com/hg-c4-1.mp4'],
            ], 200),
            'https://cdn.heygen.com/hg-c4-1.mp4' => Http::response('heygen-mp4-bytes', 200, ['Content-Type' => 'video/mp4']),
            // JSON2Video Export (json2video-assemble -> 0 Credits)
            'https://api.json2video.com/v2/movies' => Http::response(['project' => 'j2v-exp-1'], 200),
            'https://api.json2video.com/v2/movies?project=j2v-exp-1' => Http::response([
                'movie' => ['status' => 'done', 'url' => 'https://cdn.json2video.com/final.mp4', 'duration' => 5.0],
            ], 200),
            'https://cdn.json2video.com/final.mp4' => Http::response('final-mp4-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        config(['services.heygen.api_key' => 'test-heygen-key', 'services.heygen.base_url' => 'https://api.heygen.com']);

        Sanctum::actingAs($env['user']);

        // Checklist 5: Chat Gemini consumes 0 Credits, 1 daily chat, logs to ai_usage_logs
        $this->postJson("/api/v1/projects/{$env['project']->id}/script-assistant/messages", [
            'message' => 'Gợi ý tình tiết cao trào',
        ])->assertOk();
        $this->assertSame(200, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'chat',
            'credits_charged' => 0,
            'provider_cost_vnd' => 15.00,
            'status' => 'success',
        ]);

        // Stage 4 Portrait uses daily image quota ONLY -> 0 User Credits deducted, provider_cost_vnd logged!
        $this->postJson("/api/v1/projects/{$env['project']->id}/characters/{$env['hero']->id}/generate-image", [
            'tier' => 'standard',
        ])->assertCreated();
        $this->assertSame(200, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'portrait',
            'credits_charged' => 0,
            'provider_cost_vnd' => 100.00,
            'status' => 'success',
        ]);

        // Stage 6 Frame uses daily image quota ONLY (flux-2-dev default = 0đ cost, 0 User Credits deducted)
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202);
        $this->assertSame(200, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'frame',
            'credits_charged' => 0,
            'provider_cost_vnd' => 0.00,
            'status' => 'success',
        ]);

        // Stage 7 TTS uses plan voice_chars quota ONLY -> 0 User Credits deducted!
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ])->assertStatus(202);
        $this->assertSame(200, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'tts',
            'credits_charged' => 0,
            'status' => 'success',
        ]);

        // ONLY Stage 8a Video consumes Creative Credits (heygen-v2 = 3 Credits/s * 4s shot = 12 -> 200 -> 188)!
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'heygen-v2',
        ])->assertStatus(202);
        $this->assertSame(188, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('credit_transactions', ['type' => 'COMMIT', 'task_type' => 'video']);

        // Stage 8b Export is free (0 Credits)!
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/export")
            ->assertStatus(202);
        $this->assertSame(188, $env['wallet']->fresh()->availableCredits());

        // Error handling on failed Frame still logs failure without touching wallet Credits
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202);
        $this->assertSame(188, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', ['task_type' => 'frame', 'status' => 'failed']);

        // Checklist 7: Admin analytics & transactions dashboard (only Stage 8a Video charged 12 Credits!)
        Sanctum::actingAs($env['admin']);
        $usageRes = $this->getJson('/api/admin/ai/usage')->assertOk();
        $this->assertSame(12, $usageRes->json('data.summary.total_credits_charged'));
        $this->assertSame(1, $usageRes->json('data.summary.failed_requests'));
        $this->assertNotEmpty($usageRes->json('data.recent_errors'));

        $this->getJson('/api/admin/credits/transactions')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }

    public function test_checklist_6_credit_package_topup_via_vietqr_webhook_credits_wallet_and_deduplicates(): void
    {
        $env = $this->seedEnvironment(30);
        $pkg = CreditPackage::where('code', 'topup-1000')->firstOrFail();

        Sanctum::actingAs($env['user']);
        $orderRes = $this->postJson('/api/v1/credits/orders', [
            'package_code' => $pkg->code,
        ])->assertCreated();

        $orderCode = (string) $orderRes->json('order.order_code');
        $this->assertStringStartsWith('TOP', $orderCode);

        $webhookPayload = [
            'id' => 99001,
            'transferType' => 'in',
            'accountNumber' => '0123456789',
            'transferAmount' => 10000,
            'content' => "Thanh toan {$orderCode}",
        ];

        $this->withHeaders(['X-Api-Key' => 'test-webhook-key'])
            ->postJson('/api/v1/webhooks/vietqr', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('results.0.order_code', $orderCode);

        $wallet = $env['wallet']->fresh();
        $this->assertSame(30, (int) $wallet->plan_credits);
        $this->assertSame(1000, (int) $wallet->usable_credits);

        // Sending duplicate transaction is safely ignored
        $this->withHeaders(['X-Api-Key' => 'test-webhook-key'])
            ->postJson('/api/v1/webhooks/vietqr', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate_ignored');

        $this->assertSame(1000, (int) $wallet->fresh()->usable_credits);
    }

    public function test_stage_6_and_stage_8_prompt_cleanup_deduplicates_tokens_and_translates_vietnamese_context(): void
    {
        $env = $this->seedEnvironment(200);
        ProjectContext::create([
            'project_id' => $env['project']->id,
            'era' => 'Thời kỳ phong kiến cổ tích Việt Nam',
            'place' => 'Làng chài ven biển nghèo',
            'costume' => 'Áo vải thô dân gian',
            'architecture' => 'Nhà tranh vách đất',
            'negative_prompt' => 'modern architecture, deformed hands, watermark, text, blurry',
        ]);

        $env['shot']->update([
            'shot_size' => 'Viễn cảnh',
            'camera_movement' => 'Nâng máy chậm',
            'visual_prompt' => 'Extreme wide establishing shot of a weathered thatched cottage beside a gnarled starfruit tree',
            'motion_prompt' => 'Slow vertical crane up. Atmospheric morning mist slowly drifting across the rustic courtyard',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => 'era: Feudal rural Vietnam, setting: Poor coastal fishing village, costume: Rustic peasant fabric, architecture: Thatched mud-wall cottage',
                    ]]],
                ]],
            ], 200),
            'https://api.cloudflare.com/*' => Http::response([
                'result' => ['image' => base64_encode('frame-clean-png')],
                'success' => true,
            ], 200),
            'https://api.json2video.com/v2/movies' => Http::response(['project' => 'j2v-clean-1'], 200),
            'https://api.json2video.com/v2/movies?project=j2v-clean-1' => Http::response([
                'movie' => ['status' => 'done', 'url' => 'https://cdn.json2video.com/clean.mp4', 'duration' => 4.0],
            ], 200),
            'https://cdn.json2video.com/clean.mp4' => Http::response('clean-mp4-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        Sanctum::actingAs($env['user']);

        // Stage 6 Frame: shot_size not duplicated, Vietnamese context translated to English, Avoid tokens deduplicated
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202);

        $frameVariant = ShotImageVariant::where('shot_id', $env['shot']->id)->latest('id')->firstOrFail();
        $framePrompt = (string) $frameVariant->prompt_used;
        $this->assertSame(1, substr_count(strtolower($framePrompt), 'extreme wide establishing shot'));
        $this->assertStringContainsString('Feudal rural Vietnam', $framePrompt);
        $this->assertStringNotContainsString('Thời kỳ phong kiến', $framePrompt);
        $avoidFrame = explode('Avoid:', $framePrompt)[1] ?? '';
        $this->assertSame(1, substr_count(strtolower($avoidFrame), 'deformed hands'));
        $this->assertSame(1, substr_count(strtolower($avoidFrame), 'blurry'));

        // Stage 8 Video: Camera not duplicated when motion_prompt already specifies it, Avoid tokens deduplicated
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'json2video-motion',
        ])->assertStatus(202);

        $videoVariant = ShotVideoVariant::where('shot_id', $env['shot']->id)->latest('id')->firstOrFail();
        $motionPrompt = (string) $videoVariant->motion_prompt_used;
        $this->assertSame(1, substr_count(strtolower($motionPrompt), 'slow vertical crane up'));
        $this->assertStringNotContainsString('Camera: Slow vertical crane up', $motionPrompt);
        $avoidMotion = explode('Avoid:', $motionPrompt)[1] ?? '';
        $this->assertSame(1, substr_count(strtolower($avoidMotion), 'deformed hands'));
        $this->assertSame(1, substr_count(strtolower($avoidMotion), 'blurry'));
    }

    public function test_cached_system_setting_and_plans_rehydrate_safely_with_strict_cache_serialization(): void
    {
        $env = $this->seedEnvironment(50);

        // Enforce file cache store where PHP serialize/unserialize runs under Laravel 13 serializable_classes = false
        config(['cache.default' => 'file', 'cache.serializable_classes' => false]);
        Cache::setDefaultDriver('file');
        Cache::flush();

        // Prime & hit cache twice -> must always rehydrate real models/collections, never __PHP_Incomplete_Class
        $firstSettings = SystemSetting::current();
        $secondSettings = SystemSetting::current();
        $this->assertInstanceOf(SystemSetting::class, $firstSettings);
        $this->assertInstanceOf(SystemSetting::class, $secondSettings);

        $planService = app(PlanService::class);
        $firstPlans = $planService->getActivePlans();
        $secondPlans = $planService->getActivePlans();
        $this->assertCount(3, $firstPlans);
        $this->assertCount(3, $secondPlans);
        $this->assertInstanceOf(Plan::class, $secondPlans->first());

        Sanctum::actingAs($env['admin']);
        $this->getJson('/api/admin/users?per_page=15&page=1')->assertOk();
        $this->getJson('/api/admin/users?per_page=15&page=1')->assertOk();
    }

    public function test_all_video_models_charge_10_credits_per_5s_and_admin_reservations_track_lifecycle(): void
    {
        $env = $this->seedEnvironment(100);
        $pricing = app(PricingService::class);

        // Verify all 4 seeded video models bill per exact second (json2video & wan-2.1 = 2/s; omni & heygen = 3/s)
        foreach (['json2video-motion', 'wan-2.1-i2v-free'] as $code) {
            $videoModel = AiModel::where('model_code', $code)->firstOrFail();
            $this->assertFalse($videoModel->isFreeTest(), "Model {$code} should charge platform credits.");
            $this->assertSame('per_second', $videoModel->pricing_unit);
            $this->assertSame(8, $pricing->estimateCredits($videoModel, 4));
            $this->assertSame(10, $pricing->estimateCredits($videoModel, 5));
        }

        foreach (['kie-gemini-omni-1-2', 'heygen-v2'] as $code) {
            $videoModel = AiModel::where('model_code', $code)->firstOrFail();
            $this->assertFalse($videoModel->isFreeTest(), "Model {$code} should charge platform credits.");
            $this->assertSame('per_second', $videoModel->pricing_unit);
            $this->assertSame(12, $pricing->estimateCredits($videoModel, 4));
            $this->assertSame(15, $pricing->estimateCredits($videoModel, 5));
        }

        // Export remains 0 Credits
        $exportModel = AiModel::where('model_code', 'json2video-assemble')->firstOrFail();
        $this->assertTrue($exportModel->isFreeTest());
        $this->assertSame(0, $pricing->estimateCredits($exportModel, 25));

        // Admin can create a 0đ upstream model with direct 2 Credits / 1s pricing
        Sanctum::actingAs($env['admin']);
        $this->postJson('/api/admin/ai/models', [
            'task_type' => 'video',
            'driver_key' => 'kie',
            'model_code' => 'custom-free-video-test',
            'display_name' => 'Custom Free Upstream Video',
            'provider_cost_vnd' => 0,
            'credits_per_unit' => 2,
            'pricing_unit' => 'per_second',
            'is_default_for_task' => false,
        ])->assertCreated()
            ->assertJsonPath('data.credits_per_unit', 2)
            ->assertJsonPath('data.pricing_unit', 'per_second');

        // Run video generation using json2video-motion on a 4s shot (provider 0đ, user 8 Credits = 4s * 2/s)
        $frame = ShotImageVariant::create([
            'shot_id' => $env['shot']->id,
            'image_url' => 'https://example.com/frame-10.png',
            'cloudinary_public_id' => 'demo/frame-10',
            'prompt_used' => 'frame',
            'tier' => 'standard',
        ]);
        $env['shot']->update(['active_image_variant_id' => $frame->id, 'duration_seconds' => 4]);

        Http::fake([
            'https://api.json2video.com/v2/movies' => Http::response(['project' => 'j2v-clip-1'], 200),
            'https://api.json2video.com/v2/movies?project=j2v-clip-1' => Http::response([
                'movie' => ['status' => 'done', 'url' => 'https://cdn.json2video.com/clip-1.mp4', 'duration' => 4.0],
            ], 200),
            'https://cdn.json2video.com/clip-1.mp4' => Http::response('clip-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        Sanctum::actingAs($env['user']);
        $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'json2video-motion',
        ])->assertStatus(202)
            ->assertJsonPath('data.reserved_credits', 8);

        // Wallet deducted 8 Credits (100 -> 92), provider cost logged as 0đ
        $this->assertSame(92, $env['wallet']->fresh()->availableCredits());
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'video',
            'credits_charged' => 8,
            'provider_cost_vnd' => 0.00,
            'status' => 'success',
        ]);

        // Admin reservations endpoint tracks HOLD -> Provider -> COMMIT accurately
        Sanctum::actingAs($env['admin']);
        $this->getJson('/api/admin/ai/reservations?task_type=video')
            ->assertOk()
            ->assertJsonPath('data.summary.video_committed_credits', 8)
            ->assertJsonPath('data.reservations.0.held_initial_credits', 8)
            ->assertJsonPath('data.reservations.0.user_charged_credits', 8)
            ->assertJsonPath('data.reservations.0.status', 'committed');

        // Also test Admin manual release of a stuck holding reservation
        $stuckJob = AiJob::create([
            'user_id' => $env['user']->id,
            'project_id' => $env['project']->id,
            'ai_model_id' => AiModel::where('model_code', 'json2video-motion')->firstOrFail()->id,
            'job_type' => 'generate_videos',
            'subject_type' => 'episode',
            'subject_id' => $env['episode']->id,
            'status' => 'QUEUED',
            'progress' => 0,
            'payload_json' => ['shot_numbers' => [1]],
        ]);
        $holdingRes = CreditReservation::create([
            'wallet_id' => $env['wallet']->id,
            'ai_job_id' => $stuckJob->id,
            'held_amount' => 10,
            'held_plan_amount' => 10,
            'held_purchased_amount' => 0,
            'status' => 'holding',
            'expires_at' => now()->addMinutes(30),
        ]);
        $env['wallet']->update(['plan_credits' => 82, 'held_plan_credits' => 10]);

        $this->postJson("/api/admin/ai/reservations/{$holdingRes->id}/release")
            ->assertOk();
        $this->assertSame('released', $holdingRes->fresh()->status);
        $this->assertSame(92, $env['wallet']->fresh()->availableCredits());
    }

    public function test_updating_model_driver_key_syncs_provider_id_and_credits_usage_to_new_provider(): void
    {
        $env = $this->seedEnvironment(200);
        $kieModel = AiModel::where('model_code', 'nano-banana-3')->firstOrFail();
        $kieProvider = AiProvider::where('provider_name', 'kie')->firstOrFail();
        $geminiProvider = AiProvider::where('provider_name', 'gemini')->firstOrFail();

        Sanctum::actingAs($env['admin']);
        $this->putJson("/api/admin/ai/models/{$kieModel->id}", [
            'task_type' => 'portrait',
            'driver_key' => 'gemini',
            'model_code' => 'gemini-3.1-flash-image-portrait',
            'display_name' => 'Gemini Portrait Test',
            'provider_cost_vnd' => 150,
            'pricing_unit' => 'per_clip',
            'is_default_for_task' => true,
        ])->assertOk()
            ->assertJsonPath('data.driver_key', 'gemini')
            ->assertJsonPath('data.provider_id', $geminiProvider->id)
            ->assertJsonPath('data.provider_name', 'gemini');

        $this->assertSame($geminiProvider->id, (int) $kieModel->fresh()->provider_id);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'image/png',
                                'data' => base64_encode('gemini-portrait-bytes'),
                            ],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($env['user']);
        $charRes = $this->postJson("/api/v1/projects/{$env['project']->id}/characters/{$env['hero']->id}/generate-image", [
            'tier' => 'standard',
        ]);
        $this->assertSame(201, $charRes->status(), $charRes->getContent());

        $this->assertSame(0.0, (float) $kieProvider->fresh()->used_budget_vnd);
        $this->assertSame(150.0, (float) $geminiProvider->fresh()->used_budget_vnd);
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'portrait',
            'provider_id' => $geminiProvider->id,
            'model_id' => $kieModel->id,
            'status' => 'success',
        ]);
    }

    public function test_frame_generation_respects_admin_db_model_when_env_image_provider_is_kie(): void
    {
        $env = $this->seedEnvironment(200);
        config(['services.image.provider' => 'kie']);

        $geminiFrame = AiModel::where('model_code', 'gemini-3.1-flash-image')->firstOrFail();
        $geminiProvider = AiProvider::where('provider_name', 'gemini')->firstOrFail();

        Sanctum::actingAs($env['admin']);
        $this->patchJson("/api/admin/ai/models/{$geminiFrame->id}/set-default")
            ->assertOk()
            ->assertJsonPath('data.is_default_for_task', true);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'image/png',
                                'data' => base64_encode('gemini-frame-bytes'),
                            ],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($env['user']);
        $res = $this->postJson("/api/v1/projects/{$env['project']->id}/episodes/{$env['episode']->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202);

        $jobId = $res->json('data.job_id');
        $job = AiJob::findOrFail($jobId);
        $this->assertSame('COMPLETED', $job->status, (string) $job->error_message);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.kie.ai'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'generativelanguage.googleapis.com'));
        $this->assertDatabaseHas('ai_usage_logs', [
            'task_type' => 'frame',
            'provider_id' => $geminiProvider->id,
            'model_id' => $geminiFrame->id,
            'status' => 'success',
        ]);
    }

    public function test_admin_model_presets_sync_driver_and_allow_same_image_model_across_portrait_and_frame(): void
    {
        $env = $this->seedEnvironment(50);
        Sanctum::actingAs($env['admin']);

        // 1. Metadata returns task-scoped drivers & curated model presets
        $index = $this->getJson('/api/admin/ai/models')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'drivers' => [['value', 'label', 'tasks']],
                    'model_presets' => [['task_type', 'driver_key', 'model_code', 'display_name']],
                ],
            ]);

        $portraitDrivers = collect($index->json('data.drivers'))
            ->filter(fn (array $d) => in_array('portrait', $d['tasks'] ?? [], true))
            ->pluck('value')
            ->all();
        $this->assertEqualsCanonicalizing(['kie', 'cloudflare', 'gemini'], $portraitDrivers);

        // 2. Switching a model from kie -> cloudflare even with stale model_code 'nano-banana-3'
        // must automatically sync to a valid Cloudflare model_code (e.g. flux-2-dev) and not collide across tasks
        $sdxlRes = $this->postJson('/api/admin/ai/models', [
            'task_type' => 'portrait',
            'driver_key' => 'cloudflare',
            'model_code' => '@cf/stabilityai/stable-diffusion-xl-base-1.0',
            'display_name' => 'Cloudflare SDXL Base 1.0',
            'provider_cost_vnd' => 0,
            'credits_per_unit' => 8,
            'pricing_unit' => 'per_clip',
            'is_default_for_task' => false,
        ])->assertCreated()
            ->assertJsonPath('data.model_code', '@cf/stabilityai/stable-diffusion-xl-base-1.0');

        // Same model_code can also be created independently for 'frame'
        $this->postJson('/api/admin/ai/models', [
            'task_type' => 'frame',
            'driver_key' => 'cloudflare',
            'model_code' => '@cf/stabilityai/stable-diffusion-xl-base-1.0',
            'display_name' => 'Cloudflare SDXL Base 1.0 (Frame)',
            'provider_cost_vnd' => 0,
            'credits_per_unit' => 8,
            'pricing_unit' => 'per_clip',
            'is_default_for_task' => false,
        ])->assertCreated();

        // Simulate stale model_code ('nano-banana-3') sent alongside driver_key='gemini' on update
        $this->putJson('/api/admin/ai/models/'.$sdxlRes->json('data.id'), [
            'task_type' => 'portrait',
            'driver_key' => 'gemini',
            'model_code' => 'nano-banana-3',
            'display_name' => 'Gemini 3.1 Flash Image',
            'provider_cost_vnd' => 180,
            'pricing_unit' => 'per_clip',
        ])->assertOk()
            ->assertJsonPath('data.driver_key', 'gemini')
            ->assertJsonPath('data.model_code', 'gemini-3.1-flash-image');

        // Delete unused model works cleanly without missing class errors
        $this->deleteJson('/api/admin/ai/models/'.$sdxlRes->json('data.id'))
            ->assertOk();
        $this->assertDatabaseMissing('ai_models', ['id' => $sdxlRes->json('data.id')]);
    }
}

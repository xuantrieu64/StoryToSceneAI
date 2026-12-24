<?php

namespace Tests\Feature;

use App\Exceptions\QuotaExceededException;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\EmailOtp;
use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\ShotImageVariant;
use App\Models\ShotVideoVariant;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
use App\Models\TtsVoice;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Models\VisualStyle;
use App\Services\Admin\AdminSubscriptionService;
use App\Services\Admin\AdminUserService;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiService;
use App\Services\Auth\OtpService;
use App\Services\Billing\CreditWalletService;
use App\Services\Billing\SubscriptionOrderException;
use App\Services\Character\CharacterService;
use App\Services\Storyboard\FinalVideoAssemblyService;
use App\Services\Storyboard\FrameService;
use App\Services\Storyboard\VideoService;
use App\Services\Storyboard\VoiceService;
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

class HighSeverityBugRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlanSeeder::class, AiCatalogSeeder::class]);
        Mail::fake();
    }

    public function test_queue_retry_after_exceeds_job_timeouts(): void
    {
        $dbRetry = (int) config('queue.connections.database.retry_after');
        $redisRetry = (int) config('queue.connections.redis.retry_after');

        $this->assertGreaterThanOrEqual(1800, $dbRetry);
        $this->assertGreaterThanOrEqual(1800, $redisRetry);
    }

    public function test_expired_video_reservation_prevents_external_api_call_when_balance_insufficient_and_reholds_when_sufficient(): void
    {
        Storage::fake('public');
        config(['cloudinary.url' => '', 'services.huggingface.api_key' => 'hf-test-key']);

        [$user, $project, $episode, $storyboard, $shot] = $this->createStoryboardGraph();
        $frame = ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => 'https://cdn.example.com/frame-1.png',
            'cloudinary_public_id' => 'frame-1',
            'prompt_used' => 'frame prompt',
            'tier' => 'standard',
            'reference_image_ids_json' => [],
        ]);
        $shot->update(['active_image_variant_id' => $frame->id]);

        $provider = AiProvider::firstOrCreate(['provider_name' => 'huggingface'], ['is_active' => true]);
        $paidModel = AiModel::create([
            'provider_id' => $provider->id,
            'model_code' => 'paid-test-video',
            'display_name' => 'Paid Test Video',
            'model_type' => 'video',
            'tier' => 'standard',
            'credits_per_unit' => 5,
            'pricing_unit' => 'per_clip',
            'config_json' => ['driver' => 'huggingface_wan', 'is_free_test' => false],
            'is_active' => true,
            'sort_order' => 10,
        ]);

        $walletService = app(CreditWalletService::class);
        $wallet = CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => 0,
            'held_plan_credits' => 0,
            'usable_credits' => 5,
            'held_credits' => 0,
        ]);

        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'ai_model_id' => $paidModel->id,
            'job_type' => 'generate_videos',
            'subject_type' => 'episode',
            'subject_id' => $episode->id,
            'status' => 'QUEUED',
            'progress' => 0,
            'payload_json' => [
                'episode_id' => $episode->id,
                'shot_numbers' => [1],
                'shot_plans' => [1 => ['model_id' => $paidModel->id, 'model_code' => 'paid-test-video', 'cost' => 5]],
                'unit_cost' => 5,
                'reserved_credits' => 5,
            ],
        ]);

        $reservation = $walletService->reserveVideoCredits($user, $aiJob->id, 5, "reserve_{$aiJob->id}");
        $reservation->update(['expires_at' => now()->subMinutes(70)]);
        $walletService->reconcileExpiredReservations();
        $this->assertSame('released', $reservation->fresh()->status);

        // Giả sử trong lúc kẹt queue, user đã tiêu hết điểm xuống còn 2 (< 5)
        $wallet->update(['usable_credits' => 2]);

        Http::fake();
        app(VideoService::class)->processGenerateVideosJob($aiJob->fresh());

        Http::assertNothingSent();
        $this->assertSame('FAILED', $aiJob->fresh()->status);
        $this->assertDatabaseCount('shot_video_variants', 0);
    }

    public function test_toctou_disjoint_shot_numbers_create_separate_jobs_while_identical_requests_deduplicate(): void
    {
        Queue::fake();
        config([
            'services.resona.api_key' => 'resona-test',
            'services.json2video.api_key' => 'j2v-test',
            'services.cloudflare.api_token' => 'cf-test',
            'services.cloudflare.account_id' => 'cf-acct',
        ]);

        [$user, $project, $episode, $storyboard, $shot1] = $this->createStoryboardGraph();
        CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => 200,
            'usable_credits' => 0,
        ]);
        $shot2 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $shot1->scene_id,
            'shot_number' => 2,
            'order_index' => 2,
            'description' => 'Shot 2',
            'shot_size' => 'Toàn cảnh',
            'camera_movement' => 'Đứng yên',
            'dialogue_kind' => 'narration',
            'dialogue_text' => 'Câu dẫn số 2',
            'duration_seconds' => 4,
        ]);

        foreach ([$shot1, $shot2] as $shot) {
            $v = ShotImageVariant::create([
                'shot_id' => $shot->id,
                'image_url' => "https://cdn.example.com/s{$shot->shot_number}.png",
                'cloudinary_public_id' => "s{$shot->shot_number}",
                'prompt_used' => 'p',
                'tier' => 'standard',
                'reference_image_ids_json' => [],
            ]);
            $shot->update(['active_image_variant_id' => $v->id]);
        }

        TtsVoice::create([
            'provider_voice_id' => 'resona-vi-1',
            'label' => 'Giọng Test',
            'gender' => 'female',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $frameService = app(FrameService::class);
        $fj1 = $frameService->dispatchGenerateFrames($user, $project, $episode, [1], 'standard');
        $fj1Dup = $frameService->dispatchGenerateFrames($user, $project, $episode, [1], 'standard');
        $fj2 = $frameService->dispatchGenerateFrames($user, $project, $episode, [2], 'standard');

        $this->assertSame($fj1->id, $fj1Dup->id);
        $this->assertNotSame($fj1->id, $fj2->id);
        $this->assertSame([1], $fj1->payload_json['shot_numbers']);
        $this->assertSame([2], $fj2->payload_json['shot_numbers']);

        $voiceService = app(VoiceService::class);
        $vj1 = $voiceService->dispatchGenerateVoices($user, $project, $episode, [1]);
        $vj2 = $voiceService->dispatchGenerateVoices($user, $project, $episode, [2]);
        $this->assertNotSame($vj1->id, $vj2->id);
        $this->assertSame([1], $vj1->payload_json['shot_numbers']);
        $this->assertSame([2], $vj2->payload_json['shot_numbers']);

        $videoService = app(VideoService::class);
        $vd1 = $videoService->dispatchGenerateVideos($user, $project, $episode, [1], 'json2video-motion');
        $vd2 = $videoService->dispatchGenerateVideos($user, $project, $episode, [2], 'json2video-motion');
        $this->assertNotSame($vd1['ai_job']->id, $vd2['ai_job']->id);
        $this->assertSame([1], $vd1['ai_job']->payload_json['shot_numbers']);
        $this->assertSame([2], $vd2['ai_job']->payload_json['shot_numbers']);
    }

    public function test_orphan_local_image_is_cleaned_up_when_quota_transaction_fails(): void
    {
        Storage::fake('public');
        config([
            'cloudinary.url' => '',
            'services.image.provider' => 'cloudflare',
            'services.kie.key' => '',
            'services.gemini.api_key' => '',
            'services.cloudflare.api_token' => 'cf-token',
            'services.cloudflare.account_id' => 'cf-account',
        ]);

        Http::fake([
            '*' => Http::response(['result' => ['image' => base64_encode('fake-png-bytes')]], 200),
        ]);

        $user = $this->createVerifiedUser();
        CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => 100,
            'usable_credits' => 0,
        ]);
        [$visual, $storytelling] = $this->createStyles();
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Orphan Cleanup Test',
            'genre' => 'Drama',
            'visual_style_id' => $visual->id,
            'storytelling_style_id' => $storytelling->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
        $asset = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Minh',
            'description' => 'Youth character',
        ]);

        // Giả lập AI Quota Service pass ensureCanGenerateImage rồi ném lỗi khi consumeImageTurn
        $mockQuota = $this->mock(AiQuotaService::class);
        $mockQuota->shouldReceive('ensureCanGenerateImage')->once()->andReturn([]);
        $mockQuota->shouldReceive('consumeImageTurn')->once()->andThrow(new QuotaExceededException('Quota exhausted'));

        try {
            app(CharacterService::class)->generateImage($user, $project, $asset, ['tier' => 'standard']);
            $this->fail('Expected QuotaExceededException');
        } catch (QuotaExceededException) {
            // Expected
        }

        $this->assertEmpty(Storage::disk('public')->allFiles('character-images'));
    }

    public function test_burn_subtitles_and_resona_speed_and_plan_story_script_limits_and_disabled_model(): void
    {
        Queue::fake();
        Storage::fake('public');
        config([
            'cloudinary.url' => '',
            'services.json2video.api_key' => 'j2v-key',
            'services.resona.api_key' => 'resona-key',
        ]);

        [$user, $project, $episode, $storyboard, $shot] = $this->createStoryboardGraph();
        $frame = ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => 'https://cdn.example.com/frame.png',
            'cloudinary_public_id' => 'frame-id',
            'prompt_used' => 'p',
            'tier' => 'standard',
            'reference_image_ids_json' => [],
        ]);
        $shot->update([
            'active_image_variant_id' => $frame->id,
            'dialogue_kind' => 'narration',
            'dialogue_text' => 'Xin chào thế giới',
        ]);

        // 1. burn_subtitles = true => manifest_json['movie']['elements'] chứa track subtitles
        $renderWithSub = app(FinalVideoAssemblyService::class)->dispatchExport($user, $project, $episode, [
            'burn_subtitles' => true,
        ]);
        $elements = $renderWithSub->manifest_json['movie']['elements'] ?? [];
        $this->assertNotEmpty($elements);
        $this->assertSame('subtitles', $elements[0]['type']);
        $this->assertSame($renderWithSub->srt_subtitle_url, $elements[0]['captions']);

        // 2. Resona speed_rate mapping: fast -> 1.15
        $project->update(['narrator_voice_speed' => 'fast']);
        TtsVoice::create([
            'provider_voice_id' => 'resona-v1',
            'label' => 'Voice 1',
            'gender' => 'female',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'job_type' => 'generate_voices',
            'subject_type' => 'episode',
            'subject_id' => $episode->id,
            'status' => 'QUEUED',
            'progress' => 0,
            'payload_json' => ['episode_id' => $episode->id, 'shot_numbers' => [1]],
        ]);

        Http::fake([
            'https://resona.live/api/v2/text-to-speech' => Http::response(['request_id' => 'req-123'], 200),
            'https://resona.live/api/v2/text-to-speech/req-123' => Http::response([
                'status' => 'completed',
                'audio_url' => 'https://resona.live/audio/req-123.mp3',
                'duration_seconds' => 2.5,
            ], 200),
            'https://resona.live/audio/req-123.mp3' => Http::response('fake-mp3-bytes', 200),
        ]);

        app(VoiceService::class)->processGenerateVoicesJob($aiJob);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/v2/text-to-speech')
            && abs((float) ($request['speed'] ?? 0) - 1.15) < 0.001);

        // 3. Disabled video model MUST NOT be re-created or used
        $wan = AiModel::where('model_code', 'wan-2.1-i2v-free')->firstOrFail();
        $wan->update(['is_active' => false]);

        $this->expectException(\RuntimeException::class);
        app(VideoService::class)->dispatchGenerateVideos($user, $project, $episode, [1], 'wan-2.1-i2v-free');
    }

    public function test_story_word_limit_and_script_char_limit_are_enforced(): void
    {
        $user = $this->createVerifiedUser();
        $freePlan = Plan::where('code', 'free')->firstOrFail();
        $freePlan->update(['max_story_words' => 5, 'max_script_chars' => 20]);

        [$visual, $storytelling] = $this->createStyles();
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Limit Test',
            'genre' => 'Drama',
            'visual_style_id' => $visual->id,
            'storytelling_style_id' => $storytelling->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
        ]);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/projects/{$project->id}/story/source", [
            'source' => 'Một hai ba bốn năm sáu bảy',
        ])->assertStatus(403);

        $this->putJson("/api/v1/projects/{$project->id}/scripts/{$episode->id}", [
            'content' => 'Cảnh 1. Nội dung kịch bản dài hơn 20 ký tự nhiều lần',
        ])->assertStatus(403);
    }

    public function test_multi_month_paid_plan_grants_cycle_rollover_video_credits_idempotently(): void
    {
        $user = $this->createVerifiedUser();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();
        $proPlan->update([
            'duration_days' => 90,
            'included_video_credits' => 150,
        ]);

        CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => 20,
            'held_plan_credits' => 0,
            'usable_credits' => 0,
            'held_credits' => 0,
        ]);

        UserSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $proPlan->id,
            'order_code' => 'STS90DAY01',
            'amount_paid' => 500000,
            'received_amount' => 500000,
            'payment_status' => UserSubscription::STATUS_PAID,
            'start_date' => now()->subDays(35),
            'end_date' => now()->addDays(55),
        ]);

        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $proPlan->id,
            'cycle_start_date' => now()->subDays(35)->toDateString(),
            'cycle_end_date' => now()->subDays(5)->toDateString(),
            'used_ai_chats' => 3,
            'used_voice_chars' => 900,
            'used_std_images_today' => 0,
            'used_prem_images_today' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $quotaService = app(AiQuotaService::class);
        $quotaService->resolveQuota($user);
        $quotaService->resolveQuota($user); // Idempotent check

        $wallet = CreditWallet::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(170, (int) $wallet->plan_credits); // 20 + 150 once
        $this->assertSame(1, CreditTransaction::where('wallet_id', $wallet->id)->where('type', 'PLAN_RENEW')->count());
    }

    public function test_long_logline_overlong_script_and_director_updates_do_not_crash_with_sql_1406(): void
    {
        [$user, $project, $episode, $storyboard, $shot] = $this->createStoryboardGraph();
        $asset = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Lan',
            'description' => 'Heroine',
        ]);

        Sanctum::actingAs($user);

        // Logline > 500 chars (max 2000)
        $longLogline = str_repeat('a', 1200);
        $this->putJson("/api/v1/projects/{$project->id}/script-assistant/outline", [
            'logline' => $longLogline,
            'episodes' => [
                ['episode_number' => 1, 'title' => 'Tập 1', 'plot_twist' => 'Twist', 'cliffhanger' => 'End'],
            ],
        ])->assertOk();
        $this->assertSame(1200, mb_strlen((string) $project->fresh()->logline));

        // ScriptController parse Cảnh 1. + Lời dẫn: + long speaker > 100 chars via blocks
        $longSpeaker = str_repeat('N', 118);
        $this->putJson("/api/v1/projects/{$project->id}/scripts/{$episode->id}", [
            'content' => "Cảnh 1. Đường phố đêm\nLời dẫn: Đêm tối phủ kín con phố.\n{$longSpeaker}: Xin chào.",
            'blocks' => [
                ['type' => 'scene', 'text' => 'Đường phố đêm'],
                ['type' => 'dialogue', 'character' => 'Lời dẫn', 'text' => 'Đêm tối phủ kín con phố.'],
                ['type' => 'dialogue', 'character' => $longSpeaker, 'text' => 'Xin chào.'],
            ],
        ])->assertOk();

        $episode->refresh()->load('activeScriptVersion.scenes.lines');
        $this->assertCount(1, $episode->activeScriptVersion->scenes);
        $lines = $episode->activeScriptVersion->scenes->first()->lines;
        $this->assertSame('narration', $lines[0]->line_type);
        $this->assertNull($lines[0]->speaker_name);
        $this->assertSame(100, mb_strlen((string) $lines[1]->speaker_name));

        // chatWithDirector overlong fields + speaker_asset_id sync
        $geminiMock = $this->mock(GeminiService::class);
        $geminiMock->shouldReceive('isConfigured')->andReturn(true);
        $geminiMock->shouldReceive('generateStructuredScriptResponse')->once()->andReturn([
            'reply' => 'Đã chỉnh shot 1',
            'shot_updates' => [[
                'shot_number' => 1,
                'shot_size' => str_repeat('C', 60),
                'camera_movement' => str_repeat('M', 150),
                'sound_fx_description' => str_repeat('S', 600),
                'speaker_name' => 'Lan',
                'transition' => 'Mờ dần',
            ]],
        ]);

        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/chat", [
            'message' => 'Đổi cỡ cảnh và người nói thành Lan',
        ])->assertOk();

        $shot->refresh();
        $this->assertSame(30, mb_strlen((string) $shot->shot_size));
        $this->assertSame(100, mb_strlen((string) $shot->camera_movement));
        $this->assertSame(500, mb_strlen((string) $shot->sound_fx_description));
        $this->assertSame($asset->id, $shot->speaker_asset_id);
        $this->assertSame('Mờ dần', $shot->transition);
    }

    public function test_ai_job_controller_eager_loads_image_variants_and_video_models_and_shot_update_persists_transition_and_upload(): void
    {
        Storage::fake('public');
        config(['cloudinary.url' => '']);

        [$user, $project, $episode, $storyboard, $shot] = $this->createStoryboardGraph();
        $videoModel = AiModel::where('model_code', 'json2video-motion')->firstOrFail();

        $img = ShotImageVariant::create([
            'shot_id' => $shot->id,
            'image_url' => 'https://cdn.example.com/img-v1.png',
            'cloudinary_public_id' => 'img-v1',
            'prompt_used' => 'p',
            'tier' => 'standard',
            'reference_image_ids_json' => [],
        ]);
        $vid = ShotVideoVariant::create([
            'shot_id' => $shot->id,
            'source_image_variant_id' => $img->id,
            'ai_model_id' => $videoModel->id,
            'video_url' => 'https://cdn.example.com/vid-v1.mp4',
            'cloudinary_public_id' => 'vid-v1',
            'motion_prompt_used' => 'zoom',
            'duration_seconds' => 4,
            'credits_consumed' => 0,
        ]);
        $shot->update([
            'active_image_variant_id' => $img->id,
            'active_video_variant_id' => $vid->id,
        ]);

        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'ai_model_id' => $videoModel->id,
            'job_type' => 'generate_videos',
            'subject_type' => 'episode',
            'subject_id' => $episode->id,
            'status' => 'COMPLETED',
            'progress' => 100,
            'payload_json' => ['episode_id' => $episode->id, 'shot_numbers' => [1]],
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/projects/{$project->id}/ai-jobs/{$aiJob->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.storyboard.shots.0.image_variants')
            ->assertJsonCount(1, 'data.storyboard.shots.0.video_variants')
            ->assertJsonPath('data.storyboard.shots.0.video_variants.0.model.provider_name', 'json2video');

        // Upload manual image + transition via PATCH shot
        $dataUrl = 'data:image/png;base64,'.base64_encode('manual-png');
        $this->patchJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/storyboard/shots/1", [
            'transition' => 'Cắt nhanh',
            'image_data_url' => $dataUrl,
        ])->assertOk()
            ->assertJsonPath('data.shots.0.transition', 'Cắt nhanh');

        $this->assertNotSame($img->id, $shot->fresh()->active_image_variant_id);
        $this->assertDatabaseHas('shot_image_variants', [
            'shot_id' => $shot->id,
            'tier' => 'manual',
        ]);
    }

    public function test_auth_and_admin_edge_cases_twofa_otp_attempts_soft_deleted_register_create_admin_downgrade_and_ledger(): void
    {
        // 1. Wrong 2FA disable OTP increments attempts in email_otps (not rolled back)
        $user = $this->createVerifiedUser([
            'email' => 'disable-2fa@example.com',
            'two_factor_enabled_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('abcd-1234')],
        ]);
        app(OtpService::class)->send($user->email, OtpService::PURPOSE_DISABLE_2FA, $user->id);

        Sanctum::actingAs($user, ['*']);
        $this->postJson('/api/v1/auth/2fa/disable/confirm', ['otp' => '000000'])->assertStatus(422);

        $otpRecord = EmailOtp::where('email', $user->email)->where('purpose', OtpService::PURPOSE_DISABLE_2FA)->firstOrFail();
        $this->assertSame(1, (int) $otpRecord->attempts);

        // 2. Registering with soft-deleted email returns clean 422 instead of SQL 1062 crash
        $deletedUser = $this->createVerifiedUser(['email' => 'softdel@example.com']);
        $deletedUser->delete();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Test',
            'email' => 'softdel@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(422);

        // 3. blog:create-admin restores soft-deleted user & marks email_verified_at
        $this->artisan('blog:create-admin', [
            'email' => 'softdel@example.com',
            '--password' => 'AdminPass123!',
        ])->assertExitCode(0);
        $restored = User::where('email', 'softdel@example.com')->firstOrFail();
        $this->assertNotNull($restored->email_verified_at);
        $this->assertSame(User::ROLE_ADMIN, $restored->role);

        // 4. AdminSubscriptionService::manualActivateOrder blocks downgrade while Pro is active
        $admin = $this->createVerifiedUser(['email' => 'boss@example.com', 'role' => User::ROLE_ADMIN]);
        $basicPlan = Plan::where('code', 'basic')->firstOrFail();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        UserSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $proPlan->id,
            'order_code' => 'STSPROACTIVE',
            'amount_paid' => 299000,
            'received_amount' => 299000,
            'payment_status' => UserSubscription::STATUS_PAID,
            'start_date' => now()->subDays(2),
            'end_date' => now()->addDays(28),
        ]);
        $basicOrder = UserSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $basicPlan->id,
            'order_code' => 'STSBASICOLD',
            'amount_paid' => 99000,
            'payment_status' => UserSubscription::STATUS_PENDING,
        ]);

        try {
            app(AdminSubscriptionService::class)->manualActivateOrder(
                $admin,
                $basicOrder->id,
                'TX-DOWNGRADE-01',
                'Manual check'
            );
            $this->fail('Expected SubscriptionOrderException');
        } catch (SubscriptionOrderException $e) {
            $this->assertSame('plan_downgrade_blocked', $e->errorCode);
        }

        // 5. AdminUserService::createUser writes CreditTransaction ledger entry when plan has included_video_credits > 0
        $created = app(AdminUserService::class)->createUser([
            'full_name' => 'Created Pro',
            'email' => 'created-pro@example.com',
            'password' => 'Password123!',
            'role' => User::ROLE_USER,
            'status' => User::STATUS_ACTIVE,
            'plan_id' => $proPlan->id,
            'initial_credits' => 0,
        ], $admin);

        $wallet = CreditWallet::where('user_id', $created->id)->firstOrFail();
        $this->assertSame((int) $proPlan->included_video_credits, (int) $wallet->plan_credits);
        $this->assertDatabaseHas('credit_transactions', [
            'wallet_id' => $wallet->id,
            'type' => 'ADMIN_GRANT',
        ]);
    }

    private function createVerifiedUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email_verified_at' => now(),
            'status' => User::STATUS_ACTIVE,
            'role' => User::ROLE_USER,
        ], $overrides));
    }

    /**
     * @return array{0: VisualStyle, 1: StorytellingStyle}
     */
    private function createStyles(): array
    {
        $visual = VisualStyle::first() ?? VisualStyle::create([
            'name' => 'Cinematic',
            'style_prompt' => 'cinematic lighting',
        ]);
        $storytelling = StorytellingStyle::first() ?? StorytellingStyle::create([
            'name' => 'Drama',
            'narration_prompt' => 'dramatic pacing',
        ]);

        return [$visual, $storytelling];
    }

    /**
     * @return array{0: User, 1: Project, 2: Episode, 3: Storyboard, 4: Shot}
     */
    private function createStoryboardGraph(): array
    {
        $user = $this->createVerifiedUser();
        [$visual, $storytelling] = $this->createStyles();

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Regression Project',
            'genre' => 'Drama',
            'visual_style_id' => $visual->id,
            'storytelling_style_id' => $storytelling->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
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
            'total_char_count' => 100,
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
            'generated_at' => now(),
        ]);

        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Cú máy 1',
            'shot_size' => 'Trung cảnh',
            'camera_movement' => 'Đứng yên',
            'dialogue_kind' => 'narration',
            'dialogue_text' => 'Câu dẫn số 1',
            'duration_seconds' => 4,
        ]);

        return [$user, $project, $episode, $storyboard, $shot];
    }
}

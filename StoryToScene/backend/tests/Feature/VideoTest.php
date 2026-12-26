<?php

namespace Tests\Feature;

use App\Jobs\GenerateShotVideosJob;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\Chapter;
use App\Models\CreditReservation;
use App\Models\Episode;
use App\Models\Event;
use App\Models\FinalVideoRender;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectAssetImage;
use App\Models\ProjectContext;
use App\Models\Scene;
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
use App\Models\VisualStyle;
use App\Services\Ai\GeminiService;
use App\Services\Ai\HuggingFaceWanService;
use App\Services\Billing\CreditWalletService;
use App\Services\Storyboard\FrameService;
use App\Services\Storyboard\VideoPromptSanitizer;
use Database\Seeders\AiCatalogSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\PromptTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VideoTest extends TestCase
{
    use RefreshDatabase;

    private function seedVideoWorkspace(int $initialPlanCredits = 20): array
    {
        $this->seed([PlanSeeder::class, AiCatalogSeeder::class]);

        $plan = Plan::where('code', 'basic')->firstOrFail();
        $user = User::factory()->create();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'last_daily_reset' => now()->toDateString(),
        ]);

        $wallet = app(CreditWalletService::class)->getOrCreateWallet($user);
        $wallet->update(['plan_credits' => $initialPlanCredits, 'usable_credits' => 0]);

        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban low-key cinema',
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

        ProjectContext::create([
            'project_id' => $project->id,
            'era' => '2000s',
            'place' => 'Old Hanoi street',
            'costume' => 'white ao dai',
            'architecture' => 'vintage shophouse',
            'negative_prompt' => 'modern neon',
        ]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
        ]);

        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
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
            'total_shots' => 3,
            'total_duration_seconds' => 12,
        ]);

        $shot1 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Linh nhìn ra cửa sổ.',
            'visual_prompt' => 'Medium shot of Linh by rain window',
            'motion_prompt' => 'The woman slowly turns her head, fast whip pan across rain',
            'shot_size' => 'Trung cảnh',
            'camera_movement' => 'Đẩy chậm vào',
            'dialogue_kind' => 'narration',
            'dialogue_text' => 'Đêm đó mưa rất to.',
            'duration_seconds' => 4,
        ]);
        $img1 = ShotImageVariant::create([
            'shot_id' => $shot1->id,
            'image_url' => 'https://example.com/frame1.png',
            'cloudinary_public_id' => 'demo/frame1',
            'prompt_used' => 'frame 1',
            'tier' => 'standard',
        ]);
        $shot1->update(['active_image_variant_id' => $img1->id]);

        $shot2 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 2,
            'order_index' => 2,
            'description' => 'Linh nói khẽ.',
            'visual_prompt' => 'Close-up of Linh speaking',
            'motion_prompt' => 'Subtle facial movement while speaking',
            'shot_size' => 'Cận cảnh',
            'camera_movement' => 'Đứng yên',
            'dialogue_kind' => 'dialogue',
            'speaker_name' => 'Linh',
            'dialogue_text' => 'Đừng đến muộn.',
            'duration_seconds' => 6,
        ]);
        $img2 = ShotImageVariant::create([
            'shot_id' => $shot2->id,
            'image_url' => 'https://example.com/frame2.png',
            'cloudinary_public_id' => 'demo/frame2',
            'prompt_used' => 'frame 2',
            'tier' => 'standard',
        ]);
        $voice = TtsVoice::create([
            'provider_voice_id' => 'resona-1',
            'label' => 'Mai Phương',
            'gender' => 'female',
            'language' => 'vi',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $audio2 = ShotAudio::create([
            'shot_id' => $shot2->id,
            'audio_url' => 'https://example.com/audio2.mp3',
            'cloudinary_public_id' => 'demo/audio2',
            'tts_voice_id' => $voice->id,
            'speed_rate' => 'normal',
            'source_text_hash' => hash('sha256', 'Đừng đến muộn.'),
            'char_count' => 14,
            'audio_duration_seconds' => 5.5,
        ]);
        $shot2->update(['active_image_variant_id' => $img2->id, 'active_audio_id' => $audio2->id]);

        // Shot 3 has NO frame image (must be skipped by Pre-Flight Gate)
        $shot3 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 3,
            'order_index' => 3,
            'description' => 'Cảnh cuối chưa có khung hình.',
            'duration_seconds' => 4,
        ]);

        return compact('user', 'wallet', 'project', 'episode', 'storyboard', 'shot1', 'shot2', 'shot3');
    }

    public function test_video_preflight_batch_generation_partial_refund_and_clip_key_dedup(): void
    {
        Storage::fake('public');
        config([
            'services.heygen.api_key' => 'test-heygen-key',
            'services.heygen.base_url' => 'https://api.heygen.com',
            'services.json2video.key' => '',
            'services.huggingface.api_token' => '',
            'services.kie.key' => '',
            'cloudinary.url' => '',
        ]);

        // Shot 1 (4s * 3 = 12 credits) succeeds; Shot 2 (6s * 3 = 18 credits) fails on HeyGen -> Shot 1 commits 12, Shot 2 refunds 18!
        Http::fake([
            'https://api.heygen.com/v2/video/generate' => Http::sequence()
                ->push(['data' => ['video_id' => 'hg-vid-1']], 200)
                ->push(['error' => ['message' => 'HeyGen temporary 500']], 500),
            'https://api.heygen.com/v1/video_status.get*' => Http::response([
                'data' => [
                    'status' => 'completed',
                    'video_url' => 'https://cdn.heygen.com/vid-1.mp4',
                ],
            ], 200),
            'https://cdn.heygen.com/vid-1.mp4' => Http::response('fake-mp4-binary', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $data = $this->seedVideoWorkspace(35);
        Sanctum::actingAs($data['user']);

        // Rejects shot 3 directly because it lacks Keyframe Anchor from Step 6
        $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [3],
        ])->assertStatus(422);

        // Batch generate all eligible shots (shot 1: 12 + shot 2: 18 = 30 credits reserved from 35)
        $res = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [])
            ->assertStatus(202)
            ->assertJsonPath('data.allowed_shots', 2)
            ->assertJsonPath('data.reserved_credits', 30)
            ->assertJsonPath('data.skipped_missing_frame.0', 3);

        $jobId = $res->json('data.job_id');
        $this->assertNotEmpty($jobId);

        // Poll AiJob -> shot 1 succeeded (12 committed), shot 2 failed (18 refunded) -> 23 credits available!
        $poll = $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$jobId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.result_json.generated_count', 1)
            ->assertJsonPath('data.result_json.credits_committed', 12)
            ->assertJsonPath('data.result_json.credits_refunded', 18)
            ->assertJsonPath('data.wallet.plan_credits', 23)
            ->assertJsonPath('data.wallet.held_plan_credits', 0);

        $variant1 = ShotVideoVariant::where('shot_id', $data['shot1']->id)->firstOrFail();
        $this->assertSame(12, (int) $variant1->credits_consumed);
        // Verify prompt sanitizer downgraded 'fast whip pan' -> 'smooth slow horizontal pan' & added camera
        $this->assertStringContainsString('smooth slow horizontal pan', $variant1->motion_prompt_used);
        $this->assertStringContainsString('Slow cinematic dolly in', $variant1->motion_prompt_used);
        $this->assertStringContainsString('modern neon', $variant1->motion_prompt_used);
        $this->assertNotNull($variant1->clip_key);

        // Calling batch again skips shot 1 (clip_key matches) and only queues shot 2 (18 credits)!
        Queue::fake();
        $res2 = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [])
            ->assertStatus(202)
            ->assertJsonPath('data.allowed_shots', 1)
            ->assertJsonPath('data.skipped_up_to_date.0', 1)
            ->assertJsonPath('data.reserved_credits', 18);

        Queue::assertPushed(GenerateShotVideosJob::class, 1);

        // Simulate failed() hook on the queued job -> refunds the 18 reserved credits back to 23!
        $job2 = new GenerateShotVideosJob($res2->json('data.job_id'));
        $job2->failed(new \RuntimeException('Video worker crashed'));
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $data['user']->id,
            'plan_credits' => 23,
            'held_plan_credits' => 0,
        ]);
    }

    public function test_script_assistant_prompt_passes_full_events_instead_of_truncating_900_chars(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);
        $this->seed(PlanSeeder::class);
        $plan = Plan::where('code', 'free')->firstOrFail();
        $user = User::factory()->create();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'last_daily_reset' => now()->toDateString(),
        ]);

        $visualStyle = VisualStyle::create(['name' => 'Anime', 'style_prompt' => 'anime', 'sort_order' => 1, 'is_active' => true]);
        $storyStyle = StorytellingStyle::create(['name' => 'Cinematic', 'narration_prompt' => 'cinematic', 'sort_order' => 1, 'is_active' => true]);
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Truyện Dài',
            'genre' => 'Trinh thám',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storyStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'status' => 'draft',
        ]);

        $chapter = Chapter::create([
            'project_id' => $project->id,
            'chapter_number' => 1,
            'title' => 'Chương 1',
            'content' => str_repeat('Đoạn đầu chương. ', 100).'NÚT THẮT CUỐI CHƯƠNG ĐƯỢC BẢO TOÀN.',
            'summary' => 'Tóm tắt trọn vẹn từ đầu tới cuối chương.',
            'word_count' => 400,
        ]);
        Event::create([
            'chapter_id' => $chapter->id,
            'event_order' => 1,
            'description' => 'Sự kiện mở màn.',
            'hook_level' => 'high',
            'pacing' => 'fast',
            'estimated_seconds' => 10,
        ]);
        Event::create([
            'chapter_id' => $chapter->id,
            'event_order' => 2,
            'description' => 'Nút thắt cuối chương được giữ nguyên.',
            'hook_level' => 'high',
            'pacing' => 'fast',
            'estimated_seconds' => 12,
        ]);

        Sanctum::actingAs($user);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['reply' => 'OK']),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->postJson("/api/v1/projects/{$project->id}/script-assistant/messages", [
            'message' => 'Lên khung truyện giúp tôi',
        ])->assertOk();

        Http::assertSent(function ($request) {
            $sysText = $request->data()['system_instruction']['parts'][0]['text'] ?? '';

            return str_contains($sysText, 'Tóm tắt trọn vẹn từ đầu tới cuối chương.')
                && str_contains($sysText, 'Nút thắt cuối chương được giữ nguyên.');
        });
    }

    public function test_json2video_economy_and_huggingface_wan_free_test_and_final_export_pipeline(): void
    {
        Storage::fake('public');
        config([
            'services.json2video.key' => 'test-j2v-key',
            'services.json2video.base_url' => 'https://api.json2video.com/v2',
            'services.huggingface.api_token' => 'test-hf-token',
            'services.huggingface.wan_space_url' => 'https://wan-ai-wan2-1-i2v-14b-480p.hf.space',
            'services.huggingface.driver' => 'space',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://example.com/frame1.png' => Http::response('fake-png-1', 200, ['Content-Type' => 'image/png']),
            'https://api.json2video.com/v2/movies' => Http::sequence()
                ->push(['success' => true, 'project' => 'j2v-shot-1'], 200)
                ->push(['success' => true, 'project' => 'j2v-final-1'], 200),
            'https://api.json2video.com/v2/movies?project=j2v-shot-1' => Http::response([
                'success' => true,
                'movie' => [
                    'status' => 'done',
                    'url' => 'https://cdn.json2video.com/shot1.mp4',
                    'duration' => 4,
                ],
            ], 200),
            'https://api.json2video.com/v2/movies?project=j2v-final-1' => Http::response([
                'success' => true,
                'movie' => [
                    'status' => 'done',
                    'url' => 'https://cdn.json2video.com/final.mp4',
                    'duration' => 11.5,
                ],
            ], 200),
            'https://cdn.json2video.com/shot1.mp4' => Http::response('j2v-shot1-mp4', 200, ['Content-Type' => 'video/mp4']),
            'https://cdn.json2video.com/final.mp4' => Http::response('j2v-final-mp4', 200, ['Content-Type' => 'video/mp4']),
            'https://wan-ai-wan2-1-i2v-14b-480p.hf.space/gradio_api/upload' => Http::response(['/tmp/gradio/frame1.png'], 200),
            'https://wan-ai-wan2-1-i2v-14b-480p.hf.space/gradio_api/info' => Http::response([
                'named_endpoints' => [
                    '/predict' => [
                        'parameters' => [
                            ['component' => 'Image', 'parameter_name' => 'image'],
                            ['component' => 'Textbox', 'parameter_name' => 'prompt'],
                            ['component' => 'Slider', 'parameter_name' => 'duration', 'parameter_default' => 5],
                        ],
                    ],
                ],
            ], 200),
            'https://wan-ai-wan2-1-i2v-14b-480p.hf.space/gradio_api/call/predict' => Http::response(['event_id' => 'hf-evt-1'], 200),
            'https://wan-ai-wan2-1-i2v-14b-480p.hf.space/gradio_api/call/predict/hf-evt-1' => Http::response(
                "event: complete\ndata: ".json_encode([['video' => ['url' => 'https://cdn.hf.space/wan-shot1.mp4']]])."\n\n",
                200
            ),
            'https://cdn.hf.space/wan-shot1.mp4' => Http::response('hf-wan-mp4', 200, ['Content-Type' => 'video/mp4']),
        ]);

        // Video models now bill per exact second (json2video & wan-2.1 = 2 Credits/s, omni & heygen = 3 Credits/s)
        $data = $this->seedVideoWorkspace(25);
        Sanctum::actingAs($data['user']);

        // 1. Catalog lists video models priced per second
        $this->getJson('/api/v1/video-models')
            ->assertOk()
            ->assertJsonFragment(['model_code' => 'json2video-motion', 'is_free_test' => false, 'credits_per_unit' => 2, 'pricing_unit' => 'per_second', 'is_configured' => true])
            ->assertJsonFragment(['model_code' => 'wan-2.1-i2v-free', 'is_free_test' => false, 'credits_per_unit' => 2, 'pricing_unit' => 'per_second', 'is_configured' => true]);

        // 2. Generate shot 1 (4s) using json2video-motion (2 credits/sec -> 8 credits)
        $resJ2v = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'json2video-motion',
        ])
            ->assertStatus(202)
            ->assertJsonPath('data.reserved_credits', 8);

        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$resJ2v->json('data.job_id')}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.result_json.generated_count', 1);

        $variantJ2v = ShotVideoVariant::where('shot_id', $data['shot1']->id)->firstOrFail();
        $this->assertNotNull($variantJ2v->ai_model_id);
        $this->assertSame(8, (int) $variantJ2v->credits_consumed);

        // 3. Re-generate shot 1 using Hugging Face Wan 2.1 Free Test
        $resWan = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'wan-2.1-i2v-free',
        ])->assertStatus(202);

        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$resWan->json('data.job_id')}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED');

        $variants = ShotVideoVariant::where('shot_id', $data['shot1']->id)->orderBy('id')->get();
        $this->assertCount(2, $variants);

        // Switch back to variant 1 (json2video)
        $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/shots/1/video/select", [
            'variant_id' => $variantJ2v->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.shots.0.active_video_variant_id', (string) $variantJ2v->id);

        // 4. Export final movie via JSON2Video Assembly (combines video variant + frame fallback + active audio + SRT)
        $exportRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/export", [
            'aspect' => '16:9',
            'resolution' => '720p',
            'quality' => 'standard',
        ])->assertStatus(202);

        $renderId = $exportRes->json('data.id');
        $this->getJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/exports/{$renderId}")
            ->assertOk()
            ->assertJsonPath('data.render_status', 'COMPLETED')
            ->assertJsonPath('data.progress_percent', 100);

        $render = FinalVideoRender::findOrFail($renderId);
        $this->assertNotEmpty($render->final_video_url);
        $this->assertNotEmpty($render->srt_subtitle_url);
        $this->assertSame(3, $render->manifest_json['stats']['total_scenes'] ?? null);
        $this->assertSame(1, $render->manifest_json['stats']['video_clips'] ?? null);
        $this->assertSame(1, $render->manifest_json['stats']['image_fallbacks'] ?? null);
        $this->assertSame(1, $render->manifest_json['stats']['placeholder_cards'] ?? null);
        $this->assertCount(3, $render->manifest_json['movie']['scenes'] ?? []);
        $this->assertSame('#0F172A', $render->manifest_json['movie']['scenes'][2]['background-color'] ?? null);
    }

    public function test_gemini_multimodal_attaches_character_reference_images_and_aspect_ratio(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.image_model' => 'gemini-3.1-flash-image',
        ]);

        Http::fake([
            'https://example.com/linh-ref.png' => Http::response('fake-ref-bytes', 200, ['Content-Type' => 'image/png']),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'image/png',
                                'data' => base64_encode('generated-frame-bytes'),
                            ],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $gemini = app(GeminiService::class);
        $result = $gemini->generateImage('Medium shot of Linh in rain', 'standard', [
            'aspect_ratio' => '9:16',
            'negative_prompt' => 'modern cars',
            'reference_images' => [
                ['url' => 'https://example.com/linh-ref.png', 'label' => 'Linh'],
            ],
        ]);

        $this->assertSame(base64_encode('generated-frame-bytes'), $result['base64']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false;
            }
            $body = $request->data();
            $parts = $body['contents'][0]['parts'] ?? [];
            $hasInlineRef = collect($parts)->contains(fn ($p) => isset($p['inlineData']['data']));
            $ratio = $body['generationConfig']['imageConfig']['aspectRatio'] ?? '';

            return $hasInlineRef && $ratio === '9:16';
        });
    }

    public function test_release_video_reservation_does_not_restore_expired_plan_credits(): void
    {
        $data = $this->seedVideoWorkspace(10);
        $user = $data['user'];
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        UserQuota::where('user_id', $user->id)->update([
            'current_plan_id' => $proPlan->id,
            'cycle_start_date' => now()->subDays(35)->toDateString(),
            'cycle_end_date' => now()->subDays(5)->toDateString(),
        ]);

        $walletService = app(CreditWalletService::class);
        $wallet = $data['wallet'];
        $wallet->update(['plan_credits' => 10, 'usable_credits' => 5]);

        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'project_id' => $data['project']->id,
            'job_type' => 'generate_frames',
            'subject_type' => 'episode',
            'subject_id' => $data['episode']->id,
            'status' => 'QUEUED',
            'progress' => 0,
            'payload_json' => ['shot_numbers' => [1]],
        ]);

        $reservation = $walletService->reserveVideoCredits($user, $aiJob->id, 15);
        $this->assertSame(10, (int) $reservation->held_plan_amount);
        $this->assertSame(5, (int) $reservation->held_purchased_amount);

        $walletService->releaseVideoReservation($reservation);
        $freshWallet = $wallet->fresh();

        // Expired plan credits are NOT restored; purchased credits (5) ARE preserved!
        $this->assertSame(0, (int) $freshWallet->plan_credits);
        $this->assertSame(5, (int) $freshWallet->usable_credits);
        $this->assertSame(0, (int) $freshWallet->held_plan_credits);
        $this->assertSame(0, (int) $freshWallet->held_credits);
    }

    public function test_huggingface_wan_falls_back_when_primary_space_returns_404_html(): void
    {
        config([
            'services.huggingface.api_token' => 'test-hf-token',
            'services.huggingface.driver' => 'space',
            'services.huggingface.wan_space_url' => 'https://dead-space.hf.space',
            'services.huggingface.wan_fallback_space_urls' => ['https://backup-space.hf.space'],
        ]);

        Http::fake([
            'https://example.com/frame-src.png' => Http::response('fake-png-bytes', 200, ['Content-Type' => 'image/png']),
            'https://dead-space.hf.space/gradio_api/upload' => Http::response(
                '<!DOCTYPE html><html><head><title>Hugging Face – The AI community building the future.</title></head><body>404</body></html>',
                404,
                ['Content-Type' => 'text/html']
            ),
            'https://backup-space.hf.space/gradio_api/upload' => Http::response(['/tmp/gradio/frame-src.png'], 200),
            'https://backup-space.hf.space/gradio_api/info' => Http::response([
                'named_endpoints' => [
                    '/generate_video' => [
                        'parameters' => [
                            ['component' => 'Image', 'parameter_name' => 'input_image'],
                            ['component' => 'Textbox', 'parameter_name' => 'prompt'],
                            ['component' => 'Slider', 'parameter_name' => 'duration_seconds', 'parameter_default' => 3.5],
                        ],
                    ],
                ],
            ], 200),
            'https://backup-space.hf.space/gradio_api/call/generate_video' => Http::response(['event_id' => 'evt-backup-1'], 200),
            'https://backup-space.hf.space/gradio_api/call/generate_video/evt-backup-1' => Http::response(
                "event: complete\ndata: ".json_encode([['video' => ['url' => 'https://backup-space.hf.space/gradio_api/file=/tmp/out.mp4']]])."\n\n",
                200
            ),
            'https://backup-space.hf.space/gradio_api/file=/tmp/out.mp4' => Http::response('backup-mp4-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $service = app(HuggingFaceWanService::class);
        $result = $service->generateShotVideo('https://example.com/frame-src.png', 'gentle wind', 3, '16:9');

        $this->assertSame('backup-mp4-bytes', $result['video_bytes']);
        $this->assertSame('evt-backup-1', $result['external_video_id']);
    }

    public function test_huggingface_wan_sanitizes_html_error_when_all_spaces_fail(): void
    {
        config([
            'services.huggingface.api_token' => 'test-hf-token',
            'services.huggingface.driver' => 'space',
            'services.huggingface.wan_space_url' => 'https://dead-space.hf.space',
            'services.huggingface.wan_fallback_space_urls' => [],
        ]);

        Http::fake([
            'https://example.com/frame-src.png' => Http::response('fake-png-bytes', 200, ['Content-Type' => 'image/png']),
            'https://dead-space.hf.space/gradio_api/upload' => Http::response(
                '<!DOCTYPE html><html><head><title>Hugging Face – The AI community building the future.</title></head><body>404</body></html>',
                404,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $service = app(HuggingFaceWanService::class);

        try {
            $service->generateShotVideo('https://example.com/frame-src.png', 'gentle wind', 3, '16:9');
            $this->fail('Expected RuntimeException when all Spaces fail.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('404', $e->getMessage());
            $this->assertStringContainsString('Space trả về trang lỗi HTML', $e->getMessage());
            $this->assertStringNotContainsString('<!DOCTYPE html>', $e->getMessage());
        }
    }

    public function test_final_export_supports_j_cut_fade_transitions_and_medium_shot_lip_sync(): void
    {
        config([
            'services.json2video.key' => 'test-j2v-key',
            'services.json2video.base_url' => 'https://api.json2video.com/v2',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://api.json2video.com/v2/movies' => Http::response(['success' => true, 'project' => 'j2v-jcut-1'], 200),
            'https://api.json2video.com/v2/movies?project=j2v-jcut-1' => Http::response([
                'success' => true,
                'movie' => ['status' => 'done', 'url' => 'https://cdn.json2video.com/jcut.mp4', 'duration' => 8.0],
            ], 200),
            'https://cdn.json2video.com/jcut.mp4' => Http::response('jcut-mp4', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $data = $this->seedVideoWorkspace(0);
        $data['shot2']->update(['transition' => 'J-cut', 'shot_size' => 'Trung cảnh']);
        $data['shot3']->update(['transition' => 'Fade']);

        $heygen = AiModel::where('model_code', 'heygen-v2')->firstOrFail();
        $sanitizer = app(VideoPromptSanitizer::class);
        $this->assertTrue($sanitizer->shouldUseLipSync($data['shot2']->fresh('activeAudio'), $heygen));

        Sanctum::actingAs($data['user']);
        $exportRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/export", [
            'aspect' => '16:9',
            'resolution' => '720p',
            'quality' => 'standard',
        ])->assertStatus(202);

        $render = FinalVideoRender::findOrFail($exportRes->json('data.id'));
        $movieElements = $render->manifest_json['movie']['elements'] ?? [];
        $this->assertNotEmpty($movieElements);
        $this->assertSame('audio', $movieElements[0]['type'] ?? null);
        // shot 1 duration = 4.0s -> shot 2 J-cut voice starts at 3.5s
        $this->assertSame(3.5, (float) ($movieElements[0]['start'] ?? -1));
        $this->assertSame('fade', $render->manifest_json['movie']['scenes'][2]['transition']['style'] ?? null);
    }

    public function test_kie_gemini_omni_flash_generates_360p_shot_video_and_nano_banana_frame(): void
    {
        Storage::fake('public');
        config([
            'services.image.provider' => 'kie',
            'services.kie.key' => 'test-kie-key',
            'services.kie.base_url' => 'https://api.kie.ai',
            'services.kie.upload_base_url' => 'https://kieai.redpandaai.co',
            'services.kie.image_model' => 'nano-banana-3',
            'services.kie.video_model' => 'google/gemini-omni-flash-1-2',
            'services.kie.video_resolution' => '360p',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://kieai.redpandaai.co/api/file-base64-upload' => Http::response([
                'code' => 200,
                'data' => ['downloadUrl' => 'https://tempfile.redpandaai.co/storytoscene/shot1.png'],
            ], 200),
            'https://api.kie.ai/api/v1/jobs/createTask' => Http::sequence()
                ->push(['code' => 200, 'data' => ['taskId' => 'kie-frame-1']], 200)
                ->push(['code' => 200, 'data' => ['taskId' => 'kie-vid-1']], 200),
            'https://api.kie.ai/api/v1/jobs/recordInfo?taskId=kie-frame-1' => Http::response([
                'code' => 200,
                'data' => [
                    'taskId' => 'kie-frame-1',
                    'state' => 'success',
                    'resultJson' => ['resultUrls' => ['https://cdn.kie.ai/frame1.png']],
                ],
            ], 200),
            'https://cdn.kie.ai/frame1.png' => Http::response('kie-frame-bytes', 200, ['Content-Type' => 'image/png']),
            'https://api.kie.ai/api/v1/jobs/recordInfo?taskId=kie-vid-1' => Http::response([
                'code' => 200,
                'data' => [
                    'taskId' => 'kie-vid-1',
                    'state' => 'success',
                    'resultJson' => json_encode(['resultUrls' => ['https://cdn.kie.ai/omni-360p.mp4']]),
                ],
            ], 200),
            'https://cdn.kie.ai/omni-360p.mp4' => Http::response('kie-omni-mp4', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $data = $this->seedVideoWorkspace(40);
        AiModel::where('task_type', 'frame')->update(['is_default_for_task' => false]);
        AiModel::where('task_type', 'frame')->where('driver_key', 'kie')->update(['is_default_for_task' => true, 'is_active' => true]);
        Sanctum::actingAs($data['user']);

        // 1. Catalog exposes Kie Gemini Omni 1.2 Flash as free-test model
        $this->getJson('/api/v1/video-models')
            ->assertOk()
            ->assertJsonFragment(['model_code' => 'kie-gemini-omni-1-2', 'is_configured' => true]);

        // 2. Stage 6 Frame generation via Kie nano-banana-3 (premium -> 2K)
        $frameJobRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/frames/generate", [
            'tier' => 'premium',
            'shot_numbers' => [1],
        ])->assertStatus(202);
        $framePoll = $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$frameJobRes->json('data.job_id')}")
            ->assertOk();
        $this->assertSame('COMPLETED', $framePoll->json('data.status'), (string) $framePoll->json('data.error_message'));

        // 3. Stage 8 Video generation via Kie google/gemini-omni-flash-1-2 at 360p
        $vidJobRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'kie-gemini-omni-1-2',
        ])->assertStatus(202);
        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$vidJobRes->json('data.job_id')}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.result_json.generated_count', 1);

        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'api.kie.ai/api/v1/jobs/createTask')) {
                return false;
            }
            $data = $req->data();

            return ($data['model'] ?? '') === 'google/gemini-omni-flash-1-2'
                && ($data['input']['resolution'] ?? '') === '360p'
                && ($data['input']['duration'] ?? 0) === 4;
        });
    }

    public function test_kie_video_includes_character_reference_images_and_invalidates_clip_key_when_character_image_updates(): void
    {
        Storage::fake('public');
        config([
            'services.kie.key' => 'test-kie-key',
            'services.kie.base_url' => 'https://api.kie.ai',
            'services.kie.video_model' => 'google/gemini-omni-flash-1-2',
            'services.kie.video_resolution' => '360p',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://api.kie.ai/api/v1/jobs/createTask' => Http::sequence()
                ->push(['code' => 200, 'data' => ['taskId' => 'kie-ref-vid-1']], 200)
                ->push(['code' => 200, 'data' => ['taskId' => 'kie-ref-vid-2']], 200),
            'https://api.kie.ai/api/v1/jobs/recordInfo?taskId=kie-ref-vid-1' => Http::response([
                'code' => 200,
                'data' => [
                    'taskId' => 'kie-ref-vid-1',
                    'state' => 'success',
                    'resultJson' => json_encode(['resultUrls' => ['https://cdn.kie.ai/ref1.mp4']]),
                ],
            ], 200),
            'https://api.kie.ai/api/v1/jobs/recordInfo?taskId=kie-ref-vid-2' => Http::response([
                'code' => 200,
                'data' => [
                    'taskId' => 'kie-ref-vid-2',
                    'state' => 'success',
                    'resultJson' => json_encode(['resultUrls' => ['https://cdn.kie.ai/ref2.mp4']]),
                ],
            ], 200),
            'https://cdn.kie.ai/ref1.mp4' => Http::response('kie-ref-1-mp4', 200, ['Content-Type' => 'video/mp4']),
            'https://cdn.kie.ai/ref2.mp4' => Http::response('kie-ref-2-mp4', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $data = $this->seedVideoWorkspace(30);
        // Isolate character-reference invalidation test to shot 1 in batch preflight mode
        $data['shot2']->update(['active_image_variant_id' => null]);

        $character = ProjectAsset::create([
            'project_id' => $data['project']->id,
            'asset_type' => 'character',
            'name' => 'Linh',
            'description' => 'Cô gái áo dài trắng',
            'is_locked' => false,
        ]);
        $charImg1 = ProjectAssetImage::create([
            'asset_id' => $character->id,
            'version_number' => 1,
            'image_url' => 'https://cdn.example.com/linh-v1.png',
            'cloudinary_public_id' => 'demo/linh-v1',
            'prompt_used' => 'Linh v1',
            'tier' => 'standard',
        ]);
        $character->update(['approved_image_id' => $charImg1->id]);
        $data['shot1']->assets()->sync([$character->id]);

        Sanctum::actingAs($data['user']);

        // Shot 1 gets both keyframe + Linh v1 via Kie Mode A (image_urls)
        $job1 = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [1],
            'model_code' => 'kie-gemini-omni-1-2',
        ])->assertStatus(202)->json('data.job_id');

        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$job1}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.storyboard.shots.0.assets.0.approved_image_url', 'https://cdn.example.com/linh-v1.png');

        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'api.kie.ai/api/v1/jobs/createTask')) {
                return false;
            }
            $input = $req->data()['input'] ?? [];

            return ($input['image_urls'][0] ?? '') === 'https://example.com/frame1.png'
                && ($input['image_urls'][1] ?? '') === 'https://cdn.example.com/linh-v1.png'
                && ! array_key_exists('first_frame_url', $input);
        });

        // Update character with new portrait v2 -> batch preflight must NOT skip shot 1 as up-to-date
        $charImg2 = ProjectAssetImage::create([
            'asset_id' => $character->id,
            'version_number' => 2,
            'image_url' => 'https://cdn.example.com/linh-v2.png',
            'cloudinary_public_id' => 'demo/linh-v2',
            'prompt_used' => 'Linh v2',
            'tier' => 'standard',
        ]);
        $character->update(['approved_image_id' => $charImg2->id]);

        $job2Res = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'model_code' => 'kie-gemini-omni-1-2',
        ])->assertStatus(202)
            ->assertJsonPath('data.skipped_up_to_date', []);

        $job2 = $job2Res->json('data.job_id');
        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$job2}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.result_json.generated_count', 1)
            ->assertJsonPath('data.storyboard.shots.0.assets.0.approved_image_url', 'https://cdn.example.com/linh-v2.png');
    }

    public function test_video_all_or_nothing_precheck_blocks_insufficient_credits_before_gemini(): void
    {
        config([
            'services.heygen.api_key' => 'test-heygen-key',
            'services.heygen.base_url' => 'https://api.heygen.com',
            'services.json2video.key' => '',
            'services.huggingface.api_token' => '',
            'services.kie.key' => '',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);
        Http::fake();
        Queue::fake();

        // Batch requires 30 credits total (shot1 = 10, shot2 = 20); user has 25 credits -> MUST block entire batch!
        $data = $this->seedVideoWorkspace(25);
        $data['shot1']->update(['motion_prompt' => 'Nhân vật bước chậm dưới cơn mưa đêm.']);
        $data['shot2']->update(['motion_prompt' => 'Nhân vật quay đầu nhìn qua cửa sổ.']);

        Sanctum::actingAs($data['user']);

        $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [])
            ->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');

        // Zero credits -> explicit single-shot request must also block immediately before Gemini translation!
        $data['wallet']->update(['plan_credits' => 0]);
        $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/video/generate", [
            'shot_numbers' => [1],
        ])->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, AiJob::where('job_type', 'generate_videos')->count());
        $this->assertSame(0, CreditReservation::count());
    }

    public function test_dynamic_per_shot_duration_credits_and_scenery_only_frame_prompt(): void
    {
        $this->seed(AiCatalogSeeder::class);
        $this->seed(PromptTemplateSeeder::class);

        $omni = AiModel::where('model_code', 'kie-gemini-omni-1-2')->firstOrFail();
        $heygen = AiModel::where('model_code', 'heygen-v2')->firstOrFail();
        $wan = AiModel::where('model_code', 'wan-2.1-i2v-free')->firstOrFail();
        $j2v = AiModel::where('model_code', 'json2video-motion')->firstOrFail();

        $sanitizer = app(VideoPromptSanitizer::class);
        $wallet = app(CreditWalletService::class);

        // No fixed 5s/10s/15s bucketing: continuous duration clamped to each model's range
        $this->assertSame(3, $sanitizer->resolveClipDuration(3.0, $omni));
        $this->assertSame(7, $sanitizer->resolveClipDuration(7.0, $omni));
        $this->assertSame(7, $sanitizer->resolveClipDuration(7.0, $heygen));
        $this->assertSame(3, $sanitizer->resolveClipDuration(2.2, $wan));
        $this->assertSame(5, $sanitizer->resolveClipDuration(8.0, $wan));
        $this->assertSame(2, $sanitizer->resolveClipDuration(2.0, $j2v));

        // Per-second pricing scales cleanly with shot duration & model tier
        $this->assertSame(6, $wallet->calculateModelShotCost($j2v, 3.0));
        $this->assertSame(14, $wallet->calculateModelShotCost($j2v, 7.0));
        $this->assertSame(9, $wallet->calculateModelShotCost($omni, 3.0));
        $this->assertSame(21, $wallet->calculateModelShotCost($omni, 7.0));
        $this->assertSame(21, $wallet->calculateModelShotCost($heygen, 7.0));

        // Scenery-only shot (0 characters) must NOT inject human skin/actor phrases or 'natural micro-expression'
        $user = User::factory()->create();
        $style = VisualStyle::create([
            'name' => 'Điện ảnh người thật',
            'style_prompt' => 'Photorealistic live-action cinema film still, real human actor with natural skin pores, subtle natural blemishes, and lifelike eyes, shot on ARRI Alexa Mini LF',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $storyStyle = StorytellingStyle::create(['name' => 'Lãng mạn', 'narration_prompt' => 'warm calm', 'sort_order' => 1, 'is_active' => true]);
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Chuyến Tàu Đêm',
            'genre' => 'Tình cảm',
            'visual_style_id' => $style->id,
            'storytelling_style_id' => $storyStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'status' => 'draft',
        ]);
        $ep = Episode::create(['project_id' => $project->id, 'episode_number' => 1, 'title' => 'Tập 1']);
        $sv = ScriptVersion::create(['episode_id' => $ep->id, 'version_number' => 1, 'source' => 'ai', 'created_by' => $user->id]);
        $scene = Scene::create(['script_version_id' => $sv->id, 'scene_order' => 1, 'title' => 'Sân ga đêm mưa']);
        $sb = Storyboard::create(['episode_id' => $ep->id, 'script_version_id' => $sv->id, 'total_scenes' => 1, 'total_shots' => 1, 'total_duration_seconds' => 4]);
        $emptyShot = Shot::create([
            'storyboard_id' => $sb->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Toàn cảnh sân ga đêm mưa vắng lặng.',
            'visual_prompt' => 'Empty rainy old train station at night under warm streetlamps',
            'motion_prompt' => 'Raindrops falling under station lights',
            'shot_size' => 'Toàn cảnh',
            'camera_movement' => 'Nâng máy chậm',
            'duration_seconds' => 4,
        ]);

        $frameService = app(FrameService::class);
        $method = new \ReflectionMethod($frameService, 'buildFramePrompt');
        $framePrompt = $method->invoke($frameService, $project, $emptyShot, []);

        $this->assertStringContainsString('uninhabited cinematic film still', $framePrompt);
        $this->assertStringContainsString('zero people in frame', $framePrompt);
        $this->assertStringNotContainsString('natural micro-expression', $framePrompt);
        $this->assertStringNotContainsString('real human actor', $framePrompt);

        $motion = $sanitizer->sanitizeMotionPrompt($project, $emptyShot);
        $this->assertStringContainsString('no people entering frame', $motion);
    }
}

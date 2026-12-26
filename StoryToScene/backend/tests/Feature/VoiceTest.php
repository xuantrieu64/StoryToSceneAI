<?php

namespace Tests\Feature;

use App\Jobs\GenerateShotVoicesJob;
use App\Models\AiJob;
use App\Models\CreditWallet;
use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\Scene;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\ShotAudio;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
use App\Models\TtsVoice;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\VisualStyle;
use Database\Seeders\AiCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedWorkspace(): array
    {
        $plan = Plan::create([
            'code' => 'pro',
            'name' => 'Pro',
            'price_vnd' => 199000,
            'duration_days' => 30,
            'max_active_projects' => 10,
            'max_story_words' => 50000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 100,
            'daily_std_images_limit' => 50,
            'daily_prem_images_limit' => 25,
            'voice_chars_per_cycle' => 120000,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        UserQuota::create([
            'user_id' => $user->id,
            'current_plan_id' => $plan->id,
            'cycle_start_date' => now()->toDateString(),
            'cycle_end_date' => now()->addDays(30)->toDateString(),
            'used_voice_chars' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        CreditWallet::create([
            'user_id' => $user->id,
            'plan_credits' => 200,
            'usable_credits' => 0,
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Urban Cinema',
            'style_prompt' => 'urban cinema style',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $voice = TtsVoice::create([
            'provider_voice_id' => '21m00Tcm4TlvDq8ikWAM',
            'label' => 'Nữ dịu dàng (Rachel)',
            'gender' => 'female',
            'language' => 'vi',
            'preview_url' => 'https://example.com/preview.mp3',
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
            'narrator_tts_voice_id' => $voice->id,
            'narrator_voice_speed' => 'normal',
            'status' => 'draft',
        ]);

        $linh = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Linh',
            'tts_voice_id' => $voice->id,
            'voice_speed' => 'slow',
        ]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
            'status' => 'draft',
        ]);

        $scriptVersion = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        $scene = Scene::create([
            'script_version_id' => $scriptVersion->id,
            'scene_order' => 1,
            'title' => 'Cảnh 1 · Ga tàu',
            'description' => 'Trời mưa tầm tã',
        ]);

        $storyboard = Storyboard::create([
            'episode_id' => $episode->id,
            'script_version_id' => $scriptVersion->id,
            'total_scenes' => 1,
            'total_shots' => 1,
            'total_duration_seconds' => 5,
        ]);

        $shot = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Linh đứng dưới mưa.',
            'dialogue_kind' => 'dialogue',
            'speaker_asset_id' => $linh->id,
            'speaker_name' => 'Linh',
            'dialogue_text' => 'Xin chào, hôm nay trời mưa to quá.',
            'duration_seconds' => 5,
        ]);

        return compact('plan', 'user', 'voice', 'project', 'linh', 'episode', 'scene', 'storyboard', 'shot');
    }

    public function test_voice_workspace_settings_and_async_tts_generation_persist_in_shot_audios(): void
    {
        $this->seed(AiCatalogSeeder::class);

        $this->assertDatabaseHas('ai_providers', ['provider_name' => 'resona', 'is_active' => true]);
        $this->assertDatabaseHas('ai_models', [
            'model_code' => 'resona-tts-v2',
            'model_type' => 'tts',
        ]);

        Storage::fake('public');
        config([
            'services.resona.base_url' => 'https://resona.live',
            'services.resona.api_key' => 'test-resona-key',
            'services.resona.default_language' => 'vi',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://resona.live/api/v2/voices*' => Http::response([
                'voices' => [
                    [
                        'voice_id' => 'resona-vi-female-1',
                        'name' => 'Mai Phương',
                        'accent' => 'Miền Bắc',
                        'gender' => 'female',
                        'preview_url' => 'https://resona.live/previews/mai-phuong.mp3',
                    ],
                ],
                'has_more' => false,
            ], 200),
            'https://resona.live/api/v2/text-to-speech' => Http::response([
                'request_id' => 'req-123',
            ], 200),
            'https://resona.live/api/v2/text-to-speech/req-123' => Http::response([
                'status' => 'completed',
                'audio_urls' => ['https://resona.live/audio/req-123.mp3'],
            ], 200),
            'https://resona.live/audio/req-123.mp3' => Http::response(
                str_repeat("\xFF\xFB\x90\x00", 4000),
                200,
                ['Content-Type' => 'audio/mpeg']
            ),
        ]);

        $data = $this->seedWorkspace();
        Sanctum::actingAs($data['user']);

        // 1. Workspace load
        $wsRes = $this->getJson("/api/v1/projects/{$data['project']->id}/voice/workspace");
        $wsRes->assertOk()
            ->assertJsonPath('data.target_language', 'vi')
            ->assertJsonPath('data.quota.voice_chars_per_cycle', 120000);

        $syncedVoiceId = (int) $wsRes->json('data.voices.0.id');

        // 2. Update speaker setting
        $setRes = $this->putJson("/api/v1/projects/{$data['project']->id}/voice/settings", [
            'speaker_type' => 'character',
            'asset_id' => $data['linh']->id,
            'speaker_name' => 'Linh',
            'tts_voice_id' => $syncedVoiceId,
            'speed_rate' => 'fast',
        ]);
        $setRes->assertOk();
        $this->assertDatabaseHas('project_assets', [
            'id' => $data['linh']->id,
            'voice_speed' => 'fast',
        ]);

        // 3. Dispatch TTS -> 202 Accepted & poll AiJob
        $genRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ]);
        $genRes->assertStatus(202)
            ->assertJsonPath('data.job_type', 'generate_voices');

        $jobId = $genRes->json('data.job_id');
        $this->assertNotEmpty($jobId);

        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$jobId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.storyboard.shots.0.active_audio.ai_job_id', $jobId);

        $expectedChars = mb_strlen('Xin chào, hôm nay trời mưa to quá.', 'UTF-8');
        $this->assertSame('shot_audios', (new ShotAudio)->getTable());
        $this->assertDatabaseHas('shot_audios', [
            'shot_id' => $data['shot']->id,
            'tts_voice_id' => $syncedVoiceId,
            'speed_rate' => 'fast',
            'char_count' => $expectedChars,
            'ai_job_id' => $jobId,
        ]);

        $audio = ShotAudio::where('shot_id', $data['shot']->id)->firstOrFail();
        $expectedSyncedDuration = min(60.0, max(5.0, (float) ceil((float) $audio->audio_duration_seconds + 0.4)));
        $this->assertDatabaseHas('shots', [
            'id' => $data['shot']->id,
            'active_audio_id' => $audio->id,
            'duration_seconds' => $expectedSyncedDuration,
        ]);
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $data['user']->id,
            'used_voice_chars' => $expectedChars,
        ]);
        $this->assertDatabaseHas('usage_logs', [
            'user_id' => $data['user']->id,
            'project_id' => $data['project']->id,
            'resource_type' => 'voice_chars',
            'amount' => $expectedChars,
            'ai_job_id' => $jobId,
            'unique_key' => "tts_shot_audio_{$audio->id}",
        ]);
        $this->assertDatabaseHas('ai_job_attempts', [
            'job_id' => $jobId,
            'response_code' => '200',
        ]);

        // 4. Idempotency & failed() hook
        Queue::fake();
        $queued1 = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ])->assertStatus(202)
            ->assertJsonPath('data.status', 'QUEUED');

        $queuedJobId = $queued1->json('data.job_id');
        Queue::assertPushed(GenerateShotVoicesJob::class, 1);

        $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/voice/generate", [
            'shot_numbers' => [1],
        ])->assertStatus(202)
            ->assertJsonPath('data.job_id', $queuedJobId);

        Queue::assertPushed(GenerateShotVoicesJob::class, 1);
        $this->assertSame(2, AiJob::where('project_id', $data['project']->id)->count());

        $jobInstance = new GenerateShotVoicesJob($queuedJobId);
        $jobInstance->failed(new \RuntimeException('Voice worker timeout'));
        $this->assertDatabaseHas('ai_jobs', [
            'id' => $queuedJobId,
            'status' => 'FAILED',
            'progress' => 100,
            'error_message' => 'Voice worker timeout',
        ]);
    }

    public function test_new_and_renamed_characters_sync_with_voice_workspace_and_shot_speaker_resolution(): void
    {
        $this->seed(AiCatalogSeeder::class);

        Storage::fake('public');
        config([
            'services.resona.base_url' => 'https://resona.live',
            'services.resona.api_key' => 'test-resona-key',
            'services.resona.default_language' => 'vi',
            'cloudinary.url' => '',
        ]);

        Http::fake([
            'https://resona.live/api/v2/voices*' => Http::response([
                'voices' => [
                    [
                        'voice_id' => 'resona-vi-male-1',
                        'name' => 'Minh Quân',
                        'accent' => 'Miền Bắc',
                        'gender' => 'male',
                        'preview_url' => 'https://resona.live/previews/minh-quan.mp3',
                    ],
                ],
                'has_more' => false,
            ], 200),
            'https://resona.live/api/v2/text-to-speech' => Http::response([
                'request_id' => 'req-sync-1',
            ], 200),
            'https://resona.live/api/v2/text-to-speech/req-sync-1' => Http::response([
                'status' => 'completed',
                'audio_urls' => ['https://resona.live/audio/req-sync-1.mp3'],
            ], 200),
            'https://resona.live/audio/req-sync-1.mp3' => Http::response(
                str_repeat("\xFF\xFB\x90\x00", 4000),
                200,
                ['Content-Type' => 'audio/mpeg']
            ),
        ]);

        $data = $this->seedWorkspace();
        Sanctum::actingAs($data['user']);

        // 1. Create a new character without any dialogue shots yet
        $createRes = $this->postJson("/api/v1/projects/{$data['project']->id}/characters", [
            'name' => 'Người em',
            'asset_type' => 'character',
            'role_type' => 'protagonist',
            'description' => 'Chàng nông dân hiền lành mặc áo nâu.',
        ]);
        $createRes->assertCreated();
        $newCharId = (int) $createRes->json('data.id');

        // Voice workspace includes the new character even before any shot uses it
        $wsRes = $this->getJson("/api/v1/projects/{$data['project']->id}/voice/workspace");
        $wsRes->assertOk();
        $charNames = collect($wsRes->json('data.characters'))->pluck('name')->all();
        $this->assertContains('Người em', $charNames);
        $this->assertContains('Linh', $charNames);

        $syncedVoiceId = (int) $wsRes->json('data.voices.0.id');

        // 2. Assign voice to the new character using asset_id
        $this->putJson("/api/v1/projects/{$data['project']->id}/voice/settings", [
            'speaker_type' => 'character',
            'asset_id' => $newCharId,
            'speaker_name' => 'Người em',
            'tts_voice_id' => $syncedVoiceId,
            'speed_rate' => 'fast',
        ])->assertOk();

        $this->assertDatabaseHas('project_assets', [
            'id' => $newCharId,
            'tts_voice_id' => $syncedVoiceId,
            'voice_speed' => 'fast',
        ]);

        // 3. Add a shot referencing Linh by speaker_name only (speaker_asset_id = null), then rename Linh
        $unlinkedLinhShot = Shot::create([
            'storyboard_id' => $data['storyboard']->id,
            'scene_id' => $data['scene']->id,
            'shot_number' => 2,
            'order_index' => 2,
            'description' => 'Linh quay lại nhìn.',
            'dialogue_kind' => 'dialogue',
            'speaker_asset_id' => null,
            'speaker_name' => 'Linh',
            'dialogue_text' => 'Đợi mình với.',
            'duration_seconds' => 5,
        ]);

        $this->patchJson("/api/v1/projects/{$data['project']->id}/characters/{$data['linh']->id}", [
            'name' => 'Linh Chi',
        ])->assertOk();

        $wsAfterRename = $this->getJson("/api/v1/projects/{$data['project']->id}/voice/workspace");
        $wsAfterRename->assertOk();
        $this->assertContains('Linh Chi', collect($wsAfterRename->json('data.characters'))->pluck('name')->all());

        $this->assertDatabaseHas('shots', [
            'id' => $unlinkedLinhShot->id,
            'speaker_name' => 'Linh Chi',
            'speaker_asset_id' => $data['linh']->id,
        ]);
        $this->assertDatabaseHas('shots', [
            'id' => $data['shot']->id,
            'speaker_name' => 'Linh Chi',
            'speaker_asset_id' => $data['linh']->id,
        ]);

        // 4. Rename Người em -> Người em út; generate voice for shot with partial speaker_name "Người em"
        $this->patchJson("/api/v1/projects/{$data['project']->id}/characters/{$newCharId}", [
            'name' => 'Người em út',
        ])->assertOk();

        $assetCountBefore = ProjectAsset::where('project_id', $data['project']->id)->count();

        $partialShot = Shot::create([
            'storyboard_id' => $data['storyboard']->id,
            'scene_id' => $data['scene']->id,
            'shot_number' => 3,
            'order_index' => 3,
            'description' => 'Người em nói với chim thần.',
            'dialogue_kind' => 'dialogue',
            'speaker_asset_id' => null,
            'speaker_name' => 'Người em',
            'dialogue_text' => 'Chào chim thần.',
            'duration_seconds' => 5,
        ]);

        $genRes = $this->postJson("/api/v1/projects/{$data['project']->id}/episodes/{$data['episode']->id}/voice/generate", [
            'shot_numbers' => [3],
        ]);
        $genRes->assertStatus(202);
        $jobId = $genRes->json('data.job_id');

        $this->getJson("/api/v1/projects/{$data['project']->id}/ai-jobs/{$jobId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED');

        $this->assertDatabaseHas('shot_audios', [
            'shot_id' => $partialShot->id,
            'tts_voice_id' => $syncedVoiceId,
            'speed_rate' => 'fast',
            'ai_job_id' => $jobId,
        ]);

        $this->assertSame(
            $assetCountBefore,
            ProjectAsset::where('project_id', $data['project']->id)->count()
        );
    }
}

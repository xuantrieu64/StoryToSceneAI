<?php

namespace Tests\Feature;

use App\Jobs\GenerateShotFramesJob;
use App\Models\AiJob;
use App\Models\AiModel;
use App\Models\CreditWallet;
use App\Models\Episode;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectAssetImage;
use App\Models\Scene;
use App\Models\ScriptVersion;
use App\Models\Shot;
use App\Models\Storyboard;
use App\Models\StorytellingStyle;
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

class FrameTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_shot_frames_dispatches_job_and_updates_active_variant_and_progress(): void
    {
        $this->seed(AiCatalogSeeder::class);

        $this->assertDatabaseHas('ai_providers', ['provider_name' => 'cloudflare', 'is_active' => true]);
        $this->assertDatabaseHas('ai_models', [
            'model_code' => '@cf/black-forest-labs/flux-1-schnell',
            'model_type' => 'image',
        ]);

        Storage::fake('public');
        config([
            'services.image.provider' => 'cloudflare',
            'services.gemini.api_key' => '',
            'services.cloudflare.account_id' => 'test-cf-account',
            'services.cloudflare.api_token' => 'test-cf-token',
            'services.cloudflare.image_model' => '@cf/black-forest-labs/flux-1-schnell',
            'cloudinary.url' => '',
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
            'daily_std_images_limit' => 2,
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
            'used_std_images_today' => 0,
            'used_prem_images_today' => 0,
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
            'is_locked' => true,
        ]);

        $linhImg = ProjectAssetImage::create([
            'asset_id' => $linh->id,
            'version_number' => 1,
            'image_url' => 'https://res.cloudinary.com/demo/image/upload/linh.png',
            'cloudinary_public_id' => 'demo/linh',
            'prompt_used' => 'Linh portrait',
            'tier' => 'standard',
        ]);
        $linh->update(['approved_image_id' => $linhImg->id]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Lá thư không tên',
        ]);

        $version = ScriptVersion::create([
            'episode_id' => $episode->id,
            'version_number' => 1,
            'source' => 'ai',
            'total_char_count' => 50,
            'created_by' => $user->id,
        ]);
        $episode->update(['active_script_version_id' => $version->id]);

        $scene = Scene::create([
            'script_version_id' => $version->id,
            'scene_order' => 1,
            'title' => 'Tiệm sách cũ · Đêm mưa',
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
            'description' => 'Linh đứng bên cửa sổ nhìn mưa.',
            'visual_prompt' => 'Linh standing by the window looking at rain',
            'shot_size' => 'Trung cảnh',
            'camera_movement' => 'Đứng yên',
            'duration_seconds' => 4,
        ]);
        $shot->assets()->attach($linh->id);

        Sanctum::actingAs($user);

        Http::fake([
            'api.cloudflare.com/*' => Http::response([
                'result' => ['image' => base64_encode('fake-frame-png')],
                'success' => true,
            ], 200, ['Content-Type' => 'application/json']),
        ]);

        // 1. Generate frame v1 for shot 1 -> HTTP 202 Accepted + sync job executes
        $res1 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202)
            ->assertJsonPath('data.job_type', 'generate_frames');

        $jobId1 = $res1->json('data.job_id');
        $this->assertNotEmpty($jobId1);

        $poll1 = $this->getJson("/api/v1/projects/{$project->id}/ai-jobs/{$jobId1}")
            ->assertOk();
        $this->assertSame('COMPLETED', $poll1->json('data.status'), (string) $poll1->json('data.error_message'));
        $poll1->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.quota.standard.used', 1)
            ->assertJsonPath('data.quota.standard.remaining', 1)
            ->assertJsonPath('data.storyboard.shots.0.active_image_variant.shot_id', (string) $shot->id)
            ->assertJsonPath('data.storyboard.shots.0.active_image_variant.tier', 'standard')
            ->assertJsonPath('data.storyboard.shots.0.active_image_variant.reference_image_ids_json.0', $linhImg->id);

        $variant1Id = $poll1->json('data.storyboard.shots.0.active_image_variant_id');
        $this->assertEquals($variant1Id, $shot->fresh()->active_image_variant_id);

        $this->assertDatabaseHas('shot_image_variants', [
            'id' => (int) $variant1Id,
            'ai_job_id' => $jobId1,
        ]);
        $this->assertDatabaseHas('usage_logs', [
            'user_id' => $user->id,
            'project_id' => $project->id,
            'resource_type' => 'std_image',
            'ai_job_id' => $jobId1,
        ]);
        $this->assertDatabaseHas('ai_job_attempts', [
            'job_id' => $jobId1,
            'response_code' => '200',
        ]);

        // 2. Generate frame v2 for shot 1
        $res2 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202);

        $jobId2 = $res2->json('data.job_id');
        $this->getJson("/api/v1/projects/{$project->id}/ai-jobs/{$jobId2}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.quota.standard.remaining', 0);

        // 3. Switch active_image_variant_id back to variant 1
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/shots/1/frames/select", [
            'variant_id' => (int) $variant1Id,
        ])->assertOk()
            ->assertJsonPath('data.shots.0.active_image_variant_id', $variant1Id);

        // 4. Quota exceeded
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');

        // 5. Idempotency + failed() hook verification
        Queue::fake();
        $res3 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ]);
        // Note: quota is 0 above, so reset used_std_images_today to test idempotency
        UserQuota::where('user_id', $user->id)->update(['used_std_images_today' => 0]);

        $queuedRes1 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202)
            ->assertJsonPath('data.status', 'QUEUED');

        $queuedJobId = $queuedRes1->json('data.job_id');
        Queue::assertPushed(GenerateShotFramesJob::class, 1);

        // Calling again while QUEUED returns the exact same job_id without pushing a duplicate
        $queuedRes2 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertStatus(202)
            ->assertJsonPath('data.job_id', $queuedJobId);

        Queue::assertPushed(GenerateShotFramesJob::class, 1);
        $this->assertSame(3, AiJob::where('project_id', $project->id)->count());

        // Simulate failed() hook
        $jobInstance = new GenerateShotFramesJob($queuedJobId);
        $jobInstance->failed(new \RuntimeException('Worker crashed unexpectedly'));
        $this->assertDatabaseHas('ai_jobs', [
            'id' => $queuedJobId,
            'status' => 'FAILED',
            'progress' => 100,
            'error_message' => 'Worker crashed unexpectedly',
        ]);
    }

    public function test_scene_room_continuity_anchor_attaches_prior_shot_frame_in_same_scene(): void
    {
        $this->seed(AiCatalogSeeder::class);

        Storage::fake('public');
        config([
            'services.image.provider' => 'cloudflare',
            'services.gemini.api_key' => '',
            'services.cloudflare.account_id' => 'test-cf-account',
            'services.cloudflare.api_token' => 'test-cf-token',
            'cloudinary.url' => '',
        ]);

        // Set cloudflare flux-2-dev as default frame model (supports 4 ref images)
        AiModel::where('task_type', 'frame')->update(['is_default_for_task' => false]);
        AiModel::where('task_type', 'frame')
            ->where('model_code', '@cf/black-forest-labs/flux-2-dev')
            ->update(['is_default_for_task' => true, 'is_active' => true]);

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
            'used_std_images_today' => 0,
            'used_prem_images_today' => 0,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $visualStyle = VisualStyle::create([
            'name' => 'Realistic Cinema',
            'style_prompt' => 'realistic cinema',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Comedy',
            'narration_prompt' => 'comedy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Lớp học VN',
            'genre' => 'Hài',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'status' => 'draft',
        ]);

        $ronaldo = ProjectAsset::create([
            'project_id' => $project->id,
            'asset_type' => 'character',
            'name' => 'Rô Nan Đô',
            'description' => 'Áo sơ mi trắng học sinh, bảng tên Rô Nan Đô LỚP DỊU',
            'is_locked' => true,
        ]);
        $ronaldoImg = ProjectAssetImage::create([
            'asset_id' => $ronaldo->id,
            'version_number' => 1,
            'image_url' => 'https://example.test/ronaldo.png',
            'cloudinary_public_id' => 'demo/ronaldo',
            'prompt_used' => 'Ronaldo portrait',
            'tier' => 'standard',
        ]);
        $ronaldo->update(['approved_image_id' => $ronaldoImg->id]);

        $episode = Episode::create([
            'project_id' => $project->id,
            'episode_number' => 1,
            'title' => 'Tập 1',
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
            'title' => 'Phòng học Lớp Dịu',
        ]);

        $storyboard = Storyboard::create([
            'episode_id' => $episode->id,
            'script_version_id' => $version->id,
            'director_plan_json' => [
                'scenes' => [
                    [
                        'scene_order' => 1,
                        'location_lock_en' => 'Vietnamese classroom, cream walls, green barred windows, yellow wooden desks',
                    ],
                ],
            ],
            'total_scenes' => 1,
            'total_shots' => 2,
            'total_duration_seconds' => 6,
        ]);

        $shot1 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 1,
            'order_index' => 1,
            'description' => 'Cận mặt Rô Nan Đô ở bàn gỗ.',
            'visual_prompt' => 'Over the shoulder shot of Ronaldo sitting at yellow wooden desk',
            'shot_size' => 'Cận cảnh',
            'camera_movement' => 'Đứng yên',
            'duration_seconds' => 3,
        ]);
        $shot1->assets()->attach($ronaldo->id);

        $shot2 = Shot::create([
            'storyboard_id' => $storyboard->id,
            'scene_id' => $scene->id,
            'shot_number' => 2,
            'order_index' => 2,
            'description' => 'Góc đối diện giữ nguyên phòng học.',
            'visual_prompt' => 'Reverse angle over the shoulder inside the exact same classroom',
            'shot_size' => 'Cận cảnh',
            'camera_movement' => 'Đứng yên',
            'duration_seconds' => 3,
        ]);
        $shot2->assets()->attach($ronaldo->id);

        Sanctum::actingAs($user);

        $promptsSent = [];
        Http::fake(function ($request) use (&$promptsSent) {
            $url = $request->url();
            if (str_contains($url, 'api.cloudflare.com')) {
                $promptsSent[] = (string) $request->body();

                return Http::response([
                    'result' => ['image' => base64_encode('fake-frame-png')],
                    'success' => true,
                ], 200, ['Content-Type' => 'application/json']);
            }

            return Http::response('fake-ref-bytes', 200, ['Content-Type' => 'image/png']);
        });

        $res = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1, 2],
        ])->assertStatus(202);

        $jobId = $res->json('data.job_id');
        $poll = $this->getJson("/api/v1/projects/{$project->id}/ai-jobs/{$jobId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED');

        $this->assertCount(2, $promptsSent);
        $this->assertStringContainsString('Vietnamese classroom, cream walls, green barred windows, yellow wooden desks', $promptsSent[0]);
        $this->assertStringContainsString('Maintain exact identical room architecture, background wall, window/furniture positions, uniforms, and lighting continuity from image 1', $promptsSent[1]);

        $shot1ActiveId = $shot1->fresh()->active_image_variant_id;
        $this->assertNotNull($shot1ActiveId);
        $this->assertNotNull($shot2->fresh()->active_image_variant_id);
        $poll->assertJsonPath('data.storyboard.shots.1.active_image_variant.reference_image_ids_json.0', $ronaldoImg->id);
    }
}

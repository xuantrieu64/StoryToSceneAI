<?php

namespace Tests\Feature;

use App\Jobs\GenerateShotFramesJob;
use App\Models\AiJob;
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
}

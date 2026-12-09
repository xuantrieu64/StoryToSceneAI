<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FrameTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_shot_frames_with_cloudflare_and_update_active_variant(): void
    {
        Storage::fake('public');
        config([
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

        // 1. Generate frame v1 for shot 1
        $res1 = $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertCreated()
            ->assertJsonPath('data.variants.0.shot_id', (string) $shot->id)
            ->assertJsonPath('data.variants.0.tier', 'standard')
            ->assertJsonPath('data.variants.0.reference_image_ids_json.0', $linhImg->id)
            ->assertJsonPath('data.quota.standard.used', 1)
            ->assertJsonPath('data.quota.standard.remaining', 1);

        $variant1Id = $res1->json('data.variants.0.id');
        $this->assertEquals($variant1Id, $shot->fresh()->active_image_variant_id);

        // 2. Generate frame v2 for shot 1
        $this->postJson("/api/v1/projects/{$project->id}/episodes/{$episode->id}/frames/generate", [
            'tier' => 'standard',
            'shot_numbers' => [1],
        ])->assertCreated()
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
    }
}

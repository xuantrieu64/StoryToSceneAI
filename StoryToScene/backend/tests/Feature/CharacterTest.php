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
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CharacterTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlan(int $stdLimit = 2, int $premLimit = 1): Plan
    {
        return Plan::create([
            'code' => 'basic',
            'name' => 'Basic',
            'price_vnd' => 99000,
            'duration_days' => 30,
            'max_active_projects' => 3,
            'max_story_words' => 20000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 30,
            'daily_std_images_limit' => $stdLimit,
            'daily_prem_images_limit' => $premLimit,
            'voice_chars_per_cycle' => 50000,
            'is_active' => true,
        ]);
    }

    private function createProjectFor(User $user): Project
    {
        $visualStyle = VisualStyle::create([
            'name' => 'Anime 90s',
            'style_prompt' => 'anime 90s style',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $storytellingStyle = StorytellingStyle::create([
            'name' => 'Cinematic',
            'narration_prompt' => 'cinematic narration',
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

    public function test_full_character_image_version_approval_and_lock_flow(): void
    {
        Storage::fake('public');
        config([
            'services.cloudflare.account_id' => 'test-cf-account',
            'services.cloudflare.api_token' => 'test-cf-token',
            'services.cloudflare.image_model' => '@cf/black-forest-labs/flux-1-schnell',
            'cloudinary.url' => '',
        ]);

        $plan = $this->seedPlan(2, 1);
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

        $project = $this->createProjectFor($user);
        Sanctum::actingAs($user);

        // 1. Tạo nhân vật mới -> INSERT project_assets
        $createRes = $this->postJson("/api/v1/projects/{$project->id}/characters", [
            'asset_type' => 'character',
            'name' => 'Trieu',
            'description' => 'Nam 22 tuổi, áo sơ mi trắng, tóc ngắn.',
        ])->assertCreated()
            ->assertJsonPath('data.asset_type', 'character')
            ->assertJsonPath('data.name', 'Trieu')
            ->assertJsonPath('data.approved_image_id', null)
            ->assertJsonPath('data.is_locked', false);

        $assetId = $createRes->json('data.id');

        $fakePngBase64 = base64_encode('fake-png-bytes');
        Http::fake([
            'api.cloudflare.com/*' => Http::response([
                'result' => [
                    'image' => $fakePngBase64,
                ],
                'success' => true,
            ], 200, ['Content-Type' => 'application/json']),
        ]);

        // 2. Tạo ảnh v1 -> INSERT project_asset_images (version_number = 1)
        $v1Res = $this->postJson("/api/v1/projects/{$project->id}/characters/{$assetId}/generate-image", [
            'tier' => 'standard',
        ])->assertCreated()
            ->assertJsonPath('data.image.version_number', 1)
            ->assertJsonPath('data.quota.standard.used', 1)
            ->assertJsonPath('data.quota.standard.remaining', 1);

        $v1Id = $v1Res->json('data.image.id');

        // 3. Bấm "Dùng ảnh này" -> UPDATE project_assets.approved_image_id = v1Id
        $this->postJson("/api/v1/projects/{$project->id}/characters/{$assetId}/approve", [
            'image_id' => (int) $v1Id,
        ])->assertOk()
            ->assertJsonPath('data.approved_image_id', $v1Id);

        // 4. Tạo ảnh v2 -> INSERT project_asset_images (version_number = 2)
        $this->postJson("/api/v1/projects/{$project->id}/characters/{$assetId}/generate-image", [
            'tier' => 'standard',
        ])->assertCreated()
            ->assertJsonPath('data.image.version_number', 2)
            ->assertJsonPath('data.quota.standard.remaining', 0);

        // 5. Bật "Khóa ngoại hình xuyên cảnh" -> UPDATE project_assets.is_locked = 1
        $this->patchJson("/api/v1/projects/{$project->id}/characters/{$assetId}", [
            'is_locked' => true,
        ])->assertOk()
            ->assertJsonPath('data.is_locked', true);

        // 6. Hết lượt standard -> bị chặn 403 QUOTA_EXCEEDED
        $this->postJson("/api/v1/projects/{$project->id}/characters/{$assetId}/generate-image", [
            'tier' => 'standard',
        ])->assertStatus(403)
            ->assertJsonPath('error', 'QUOTA_EXCEEDED');

        // 7. Xóa nhân vật
        $this->deleteJson("/api/v1/projects/{$project->id}/characters/{$assetId}")
            ->assertOk();

        $this->assertDatabaseCount('project_assets', 0);
        $this->assertDatabaseCount('project_asset_images', 0);
    }
}

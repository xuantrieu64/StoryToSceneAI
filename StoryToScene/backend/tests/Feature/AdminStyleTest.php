<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\VisualStyle;
use Database\Seeders\StyleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminStyleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config()->set('cloudinary.url', null);
    }

    public function test_public_style_write_endpoints_are_removed_and_read_requires_auth(): void
    {
        $this->seed(StyleCatalogSeeder::class);

        // Không còn endpoint POST công khai tạo style
        $this->postJson('/api/v1/visual-styles', ['name' => 'Hack'])->assertStatus(405);
        $this->postJson('/api/v1/storytelling-styles', ['name' => 'Hack'])->assertStatus(405);

        // GET cần đăng nhập
        $this->getJson('/api/v1/visual-styles')->assertUnauthorized();
        $this->getJson('/api/v1/storytelling-styles')->assertUnauthorized();

        $user = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($user);

        // User thường chỉ đọc danh sách active với HTTP 200
        VisualStyle::query()->create([
            'name' => 'Hidden Style',
            'style_prompt' => 'hidden',
            'sort_order' => 99,
            'is_active' => false,
        ]);

        $this->getJson('/api/v1/visual-styles')
            ->assertOk()
            ->assertJsonCount(5, 'visual_styles');

        $this->getJson('/api/v1/storytelling-styles')
            ->assertOk()
            ->assertJsonCount(5, 'storytelling_styles');

        // Không thể gọi /api/admin/visual-styles hoặc storytelling-styles
        $this->getJson('/api/admin/visual-styles')->assertForbidden();
        $this->getJson('/api/admin/storytelling-styles')->assertForbidden();
        $this->postJson('/api/admin/visual-styles', [])->assertForbidden();
        $this->postJson('/api/admin/storytelling-styles', [])->assertForbidden();
    }

    public function test_admin_can_crud_reorder_and_manage_images_for_both_style_catalogs(): void
    {
        $this->seed(StyleCatalogSeeder::class);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);

        // 1. Visual Style CRUD + upload ảnh + sửa + remove_image + xóa
        $image1 = UploadedFile::fake()->image('noir.png', 640, 400);
        $createVisual = $this->post('/api/admin/visual-styles', [
            'name' => 'Film Noir',
            'description' => 'Trắng đen tương phản cao.',
            'style_prompt' => 'Black and white film noir, chiaroscuro lighting, rain slick streets',
            'is_active' => '1',
            'image' => $image1,
        ])->assertCreated();

        $visualId = (int) $createVisual->json('data.id');
        $visualRecord = VisualStyle::findOrFail($visualId);
        $this->assertNotNull($visualRecord->created_at);
        $this->assertNotNull($visualRecord->image_url);
        $this->assertStringStartsWith('local:', (string) $visualRecord->image_public_id);
        $firstStoredPath = substr((string) $visualRecord->image_public_id, strlen('local:'));
        Storage::disk('public')->assertExists($firstStoredPath);

        // Stats phản ánh đúng
        $this->getJson('/api/admin/visual-styles/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 6)
            ->assertJsonPath('data.active', 6);

        // Update qua POST _method=PUT kèm remove_image
        $this->post("/api/admin/visual-styles/{$visualId}", [
            '_method' => 'PUT',
            'name' => 'Film Noir 1940s',
            'description' => 'Phong cách trinh thám cổ điển.',
            'style_prompt' => '1940s detective film noir, hard shadows, moody smoke',
            'sort_order' => 10,
            'is_active' => '1',
            'remove_image' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Film Noir 1940s')
            ->assertJsonPath('data.image_url', null);

        Storage::disk('public')->assertMissing($firstStoredPath);

        // Reorder
        $allIds = VisualStyle::query()->orderBy('id')->pluck('id')->all();
        $reversed = array_reverse($allIds);
        $this->postJson('/api/admin/visual-styles/reorder', ['ordered_ids' => $reversed])
            ->assertOk();
        $this->assertSame(1, VisualStyle::findOrFail($reversed[0])->sort_order);

        // Delete style chưa gắn project
        $this->deleteJson("/api/admin/visual-styles/{$visualId}")->assertOk();
        $this->assertDatabaseMissing('visual_styles', ['id' => $visualId]);

        // 2. Storytelling Style CRUD + toggle
        $createStory = $this->postJson('/api/admin/storytelling-styles', [
            'name' => 'Tài liệu điều tra',
            'description' => 'Giọng dẫn khách quan, phân tích từng mốc thời gian.',
            'narration_prompt' => 'Dẫn chuyện như phim tài liệu điều tra: rõ mốc thời gian, giọng bình tĩnh sắc lạnh.',
            'is_active' => true,
        ])->assertCreated();

        $storyId = (int) $createStory->json('data.id');

        $this->patchJson("/api/admin/storytelling-styles/{$storyId}/toggle", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->deleteJson("/api/admin/storytelling-styles/{$storyId}")->assertOk();
        $this->assertSame(7, ActivityLog::where('user_id', $admin->id)->count());
    }

    public function test_business_guards_block_deleting_in_use_style_and_disabling_last_active_style(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $creator = User::factory()->create(['role' => User::ROLE_USER]);

        $onlyVisual = VisualStyle::query()->create([
            'name' => 'Only Visual',
            'style_prompt' => 'cinema',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $onlyStory = StorytellingStyle::query()->create([
            'name' => 'Only Story',
            'narration_prompt' => 'dramatic',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Project::query()->create([
            'user_id' => $creator->id,
            'title' => 'Project dùng style',
            'genre' => 'drama',
            'project_type' => 'novel',
            'visual_style_id' => $onlyVisual->id,
            'storytelling_style_id' => $onlyStory->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($admin);

        // Không được xóa style đang có project tham chiếu (409)
        $this->deleteJson("/api/admin/visual-styles/{$onlyVisual->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'style_in_use');

        $this->deleteJson("/api/admin/storytelling-styles/{$onlyStory->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'style_in_use');

        // Không được tắt style hoạt động cuối cùng (422)
        $this->patchJson("/api/admin/visual-styles/{$onlyVisual->id}/toggle", ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('code', 'last_active_style_protected');

        $this->patchJson("/api/admin/storytelling-styles/{$onlyStory->id}/toggle", ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('code', 'last_active_style_protected');

        // Kiểm tra trùng tên bị chặn (422)
        $this->postJson('/api/admin/visual-styles', [
            'name' => 'Only Visual',
            'style_prompt' => 'another prompt',
            'is_active' => true,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Plan\PlanService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(PlanSeeder::class);
    }

    public function test_non_admin_users_are_forbidden_from_admin_plan_endpoints(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        $freePlan = Plan::query()->where('code', Plan::CODE_FREE)->firstOrFail();

        Sanctum::actingAs($regularUser);

        $this->getJson('/api/admin/plans')->assertForbidden();
        $this->getJson("/api/admin/plans/{$freePlan->id}")->assertForbidden();
        $this->postJson('/api/admin/plans', $this->validPayload())->assertForbidden();
        $this->putJson("/api/admin/plans/{$freePlan->id}", $this->validPayload(['code' => 'free', 'price_vnd' => 0]))->assertForbidden();
        $this->patchJson("/api/admin/plans/{$freePlan->id}/toggle", ['is_active' => false])->assertForbidden();
        $this->deleteJson("/api/admin/plans/{$freePlan->id}")->assertForbidden();
    }

    public function test_admin_can_crud_plans_and_clears_public_plan_cache(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // Làm nóng cache public /api/v1/plans (ban đầu có 3 gói: free, basic, pro)
        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(3, 'plans');
        $this->assertTrue(Cache::has(PlanService::ACTIVE_PLANS_CACHE_KEY));

        Sanctum::actingAs($admin);

        // Create
        $createRes = $this->postJson('/api/admin/plans', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.code', 'studio')
            ->assertJsonPath('data.price_vnd', 499000)
            ->assertJsonPath('data.max_script_chars', 120000)
            ->assertJsonPath('data.daily_ai_chats_limit', 250)
            ->assertJsonPath('data.voice_chars_per_cycle', 300000)
            ->assertJsonPath('data.included_video_credits', 1000)
            ->assertJsonPath('data.is_active', true);

        $studioId = (int) $createRes->json('data.id');

        // Cache phải bị xóa và public /api/v1/plans trả 4 gói ngay lập tức
        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(4, 'plans')
            ->assertJsonPath('plans.3.code', 'studio')
            ->assertJsonPath('plans.3.included_video_credits', 1000);

        // Update
        $this->putJson("/api/admin/plans/{$studioId}", $this->validPayload([
            'name' => 'Studio Ultra',
            'price_vnd' => 599000,
            'included_video_credits' => 1500,
        ]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Studio Ultra')
            ->assertJsonPath('data.price_vnd', 599000)
            ->assertJsonPath('data.included_video_credits', 1500);

        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonPath('plans.3.name', 'Studio Ultra')
            ->assertJsonPath('plans.3.included_video_credits', 1500);

        // Toggle inactive -> public API chỉ còn 3 gói active
        $this->patchJson("/api/admin/plans/{$studioId}/toggle", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(3, 'plans');

        // Delete gói chưa có đơn/user tham chiếu
        $this->deleteJson("/api/admin/plans/{$studioId}")
            ->assertOk();

        $this->assertDatabaseMissing('plans', ['id' => $studioId]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'admin.plan.deleted',
            'entity_name' => 'plans',
            'entity_id' => (string) $studioId,
        ]);
    }

    public function test_default_free_plan_and_in_use_plans_are_protected_from_accidental_disable_or_delete(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $customer = User::factory()->create(['role' => User::ROLE_USER]);
        $freePlan = Plan::query()->where('code', Plan::CODE_FREE)->firstOrFail();
        $basicPlan = Plan::query()->where('code', 'basic')->firstOrFail();

        UserSubscription::query()->create([
            'user_id' => $customer->id,
            'plan_id' => $basicPlan->id,
            'order_code' => 'STS_TEST_IN_USE',
            'amount_paid' => 99000,
            'received_amount' => 0,
            'payment_method' => 'vietqr',
            'payment_status' => UserSubscription::STATUS_PENDING,
        ]);

        Sanctum::actingAs($admin);

        // Không được xóa hoặc vô hiệu hóa gói free mặc định
        $this->deleteJson("/api/admin/plans/{$freePlan->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'cannot_delete_default_free');

        $this->patchJson("/api/admin/plans/{$freePlan->id}/toggle", ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('code', 'cannot_deactivate_default_free');

        // Không được đổi mã / đặt giá > 0 / tắt active qua PUT
        $this->putJson("/api/admin/plans/{$freePlan->id}", $this->validPayload([
            'code' => 'free_renamed',
            'price_vnd' => 0,
            'duration_days' => 0,
        ]))->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->putJson("/api/admin/plans/{$freePlan->id}", $this->validPayload([
            'code' => 'free',
            'price_vnd' => 10000,
            'duration_days' => 30,
        ]))->assertStatus(422)->assertJsonValidationErrors(['price_vnd']);

        $this->putJson("/api/admin/plans/{$freePlan->id}", $this->validPayload([
            'code' => 'free',
            'price_vnd' => 0,
            'duration_days' => 0,
            'is_active' => false,
        ]))->assertStatus(422)->assertJsonPath('code', 'cannot_deactivate_default_free');

        // Nhưng được phép cập nhật hạn mức của gói free
        $this->putJson("/api/admin/plans/{$freePlan->id}", $this->validPayload([
            'code' => 'free',
            'name' => 'Miễn phí nâng cấp',
            'price_vnd' => 0,
            'duration_days' => 0,
            'daily_ai_chats_limit' => 15,
            'included_video_credits' => 45,
            'is_active' => true,
        ]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Miễn phí nâng cấp')
            ->assertJsonPath('data.daily_ai_chats_limit', 15)
            ->assertJsonPath('data.included_video_credits', 45);

        // Không được xóa gói đang có đơn hàng / người dùng tham chiếu
        $this->deleteJson("/api/admin/plans/{$basicPlan->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'plan_in_use');

        $this->assertDatabaseHas('plans', ['id' => $freePlan->id, 'is_active' => true]);
        $this->assertDatabaseHas('plans', ['id' => $basicPlan->id]);
        $this->assertSame(1, ActivityLog::where('action', 'admin.plan.updated')->count());
    }

    public function test_validation_rejects_paid_plan_with_zero_duration_and_duplicate_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/plans', $this->validPayload([
            'code' => 'invalid_paid',
            'price_vnd' => 99000,
            'duration_days' => 0,
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duration_days']);

        $this->postJson('/api/admin/plans', $this->validPayload([
            'code' => 'pro',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'studio',
            'name' => 'Studio',
            'price_vnd' => 499000,
            'duration_days' => 30,
            'max_active_projects' => 50,
            'max_story_words' => 200000,
            'max_script_chars' => 120000,
            'daily_ai_chats_limit' => 250,
            'daily_std_images_limit' => 150,
            'daily_prem_images_limit' => 60,
            'voice_chars_per_cycle' => 300000,
            'included_video_credits' => 1000,
            'is_active' => true,
        ], $overrides);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\CreditWallet;
use App\Models\Plan;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\VisualStyle;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
    }

    private function createAdmin(array $attrs = []): User
    {
        $admin = User::factory()->create($attrs);
        $admin->forceFill([
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        return $admin;
    }

    public function test_guests_and_non_admins_cannot_access_admin_users_api(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->getJson('/api/admin/users/stats')->assertUnauthorized();
        $this->postJson('/api/admin/users', [])->assertUnauthorized();

        $normalUser = User::factory()->create();
        Sanctum::actingAs($normalUser);

        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/users/stats')->assertForbidden();
        $this->postJson('/api/admin/users', [])->assertForbidden();
    }

    public function test_admin_can_crud_users_and_view_detail_and_stats(): void
    {
        $admin = $this->createAdmin(['full_name' => 'Quản trị viên']);
        Sanctum::actingAs($admin);

        $proPlan = Plan::query()->where('code', 'pro')->firstOrFail();

        // Create
        $createRes = $this->postJson('/api/admin/users', [
            'full_name' => 'Nguyễn Văn An',
            'email' => 'an.nguyen@example.com',
            'password' => 'SecretPass123!',
            'role' => 'user',
            'status' => 'Active',
            'email_verified' => true,
            'plan_id' => $proPlan->id,
            'initial_credits' => 500,
        ])->assertCreated();

        $userId = $createRes->json('data.id');
        $createRes->assertJsonPath('data.full_name', 'Nguyễn Văn An')
            ->assertJsonPath('data.plan.code', 'pro')
            ->assertJsonPath('data.credits.usable_credits', 500)
            ->assertJsonPath('data.email_verified', true);

        // Stats
        $this->getJson('/api/admin/users/stats')
            ->assertOk()
            ->assertJsonPath('data.total.count', 2)
            ->assertJsonPath('data.active.count', 2)
            ->assertJsonPath('data.restricted.count', 0)
            ->assertJsonPath('data.trashed.count', 0);

        // List + search
        $this->getJson('/api/admin/users?q=an.nguyen')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'an.nguyen@example.com');

        // Detail
        $this->getJson("/api/admin/users/{$userId}")
            ->assertOk()
            ->assertJsonPath('data.quota.plan.code', 'pro')
            ->assertJsonPath('data.wallet.usable_credits', 500);

        // Update
        $this->putJson("/api/admin/users/{$userId}", [
            'full_name' => 'Nguyễn Văn An Updated',
            'email' => 'an.nguyen@example.com',
            'role' => 'admin',
            'status' => 'Active',
            'email_verified' => true,
            'plan_id' => $proPlan->id,
        ])->assertOk()
            ->assertJsonPath('data.full_name', 'Nguyễn Văn An Updated')
            ->assertJsonPath('data.role', 'admin');

        // Adjust credits
        $this->postJson("/api/admin/users/{$userId}/credits", [
            'amount' => 250,
            'reason' => 'Thưởng sự kiện',
        ])->assertOk()
            ->assertJsonPath('data.credits.usable_credits', 750);

        $this->postJson("/api/admin/users/{$userId}/credits", [
            'amount' => -1000,
            'reason' => 'Không hợp lệ',
        ])->assertUnprocessable();

        // Soft delete + restore
        $this->deleteJson("/api/admin/users/{$userId}")->assertOk();
        $this->assertSoftDeleted('users', ['id' => $userId]);

        $this->getJson('/api/admin/users?status=trashed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_trashed', true);

        $this->postJson("/api/admin/users/{$userId}/restore")
            ->assertOk()
            ->assertJsonPath('data.is_trashed', false);

        $this->assertNotSoftDeleted('users', ['id' => $userId]);
        $this->assertTrue(ActivityLog::query()->where('entity_name', 'users')->where('entity_id', (string) $userId)->exists());
    }

    public function test_suspending_user_revokes_tokens_and_blocks_login(): void
    {
        $admin = $this->createAdmin();
        $target = User::factory()->create([
            'email' => 'locked@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
        ]);
        $target->createToken('access-session', ['*'], now()->addHours(2));

        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/users/{$target->id}/status", [
            'status' => 'Suspended',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Suspended');

        $this->assertSame(0, $target->tokens()->count());

        $this->postJson('/api/v1/auth/login', [
            'email' => 'locked@example.com',
            'password' => 'Password123!',
            'remember' => false,
        ])->assertForbidden()
            ->assertJsonPath('code', 'account_suspended');
    }

    public function test_admin_cannot_demote_suspend_or_delete_self(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$admin->id}", [
            'full_name' => $admin->full_name,
            'email' => $admin->email,
            'role' => 'user',
            'status' => 'Active',
        ])->assertUnprocessable();

        $this->patchJson("/api/admin/users/{$admin->id}/status", [
            'status' => 'Banned',
        ])->assertUnprocessable();

        $this->deleteJson("/api/admin/users/{$admin->id}")->assertUnprocessable();
    }

    public function test_online_presence_updates_on_heartbeat_and_clears_on_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'online@example.com',
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
        ]);

        // Login via v1 endpoint
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'online@example.com',
            'password' => 'Password123!',
            'remember' => false,
        ])->assertOk();

        $token = $loginRes->json('token');

        $admin = $this->createAdmin();
        $adminToken = $admin->createToken('test-admin')->plainTextToken;

        // User is online right after login
        $this->withToken($adminToken)
            ->getJson('/api/admin/users?online_only=1&q=online@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_online', true);

        // User logs out with their Bearer token
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // Admin sees user is immediately offline
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->getJson('/api/admin/users?online_only=1&q=online@example.com')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($adminToken)
            ->getJson('/api/admin/users?q=online@example.com')
            ->assertOk()
            ->assertJsonPath('data.0.is_online', false);
    }

    public function test_force_delete_blocks_when_user_has_projects_and_succeeds_when_clean(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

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

        $userWithProject = User::factory()->create();
        Project::query()->create([
            'user_id' => $userWithProject->id,
            'project_type' => 'short_story',
            'title' => 'Dự án bảo toàn',
            'genre' => 'drama',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storytellingStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '9:16',
            'status' => 'draft',
        ]);
        $userWithProject->delete();

        $this->deleteJson("/api/admin/users/{$userWithProject->id}?force=1")->assertStatus(409);

        $cleanUser = User::factory()->create();
        CreditWallet::query()->create(['user_id' => $cleanUser->id, 'usable_credits' => 0]);
        $cleanUser->delete();

        $this->deleteJson("/api/admin/users/{$cleanUser->id}?force=1")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $cleanUser->id]);
    }
}

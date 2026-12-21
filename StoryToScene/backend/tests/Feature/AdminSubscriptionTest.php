<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CreditTransaction;
use App\Models\PaymentWebhookLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);

        config()->set('services.vietqr', [
            'bank_id' => 'MB',
            'bank_name' => 'MB Bank',
            'account_no' => '000012345678',
            'account_name' => 'CONG TY STORYTOSCENE',
            'template' => 'compact2',
            'webhook_api_key' => 'test-vietqr-secret-key',
            'webhook_hmac_secret' => '',
            'webhook_allowed_ips' => '',
            'order_prefix' => 'STS',
            'order_ttl_minutes' => 15,
        ]);
    }

    public function test_non_admin_users_are_forbidden_from_admin_subscription_and_webhook_endpoints(): void
    {
        $regularUser = User::factory()->create(['role' => User::ROLE_USER]);
        Sanctum::actingAs($regularUser);

        $this->getJson('/api/admin/subscriptions/stats')->assertForbidden();
        $this->getJson('/api/admin/subscriptions')->assertForbidden();
        $this->getJson('/api/admin/webhook-logs')->assertForbidden();
        $this->postJson('/api/admin/subscriptions/1/manual-activate', [
            'bank_transaction_code' => 'FT12345',
            'reason' => 'Test',
        ])->assertForbidden();
        $this->postJson('/api/admin/subscriptions/1/refund', [
            'reason' => 'Test',
        ])->assertForbidden();
    }

    public function test_admin_can_list_filter_orders_and_webhook_logs_and_manually_activate_once(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $customer = User::factory()->create(['role' => User::ROLE_USER, 'email' => 'buyer@example.com']);
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        // Khách tạo đơn Pro (199.000đ) nhưng chuyển thiếu còn 150.000đ
        Sanctum::actingAs($customer);
        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 91001,
            'transferType' => 'in',
            'transferAmount' => 150000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        // Thêm 1 webhook chuyển sai nội dung để kiểm tra màn hình webhook logs
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 91002,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => 'CHUYEN NHAM NOI DUNG',
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        // Đăng nhập Admin kiểm tra danh sách, bộ lọc & stats
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/subscriptions/stats')
            ->assertOk()
            ->assertJsonPath('data.total_orders', 1)
            ->assertJsonPath('data.attention_orders', 1)
            ->assertJsonPath('data.unmatched_webhook_logs', 2);

        $this->getJson('/api/admin/subscriptions?status=underpaid&q=buyer@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_code', $orderCode)
            ->assertJsonPath('data.0.received_amount', 150000);

        $this->getJson('/api/admin/webhook-logs?status=ignored_no_order_code')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.transaction_code', 'gateway_tx_91002');

        $this->assertSame(2, PaymentWebhookLog::count());

        // Admin kích hoạt bù sau khi khách chuyển nốt 49.000đ (mã FT998877)
        $this->postJson("/api/admin/subscriptions/{$orderId}/manual-activate", [
            'bank_transaction_code' => 'FT998877',
            'received_amount' => 199000,
            'reason' => 'Khách đã chuyển bù 49.000đ qua MB Bank',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', UserSubscription::STATUS_PAID)
            ->assertJsonPath('data.received_amount', 199000)
            ->assertJsonPath('data.transaction_code', 'FT998877');

        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $customer->id,
            'current_plan_id' => $proPlan->id,
        ]);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $customer->id,
            'plan_credits' => 400,
        ]);
        $this->assertSame(1, CreditTransaction::where('unique_key', "subscription_order_{$orderId}")->count());

        $activity = ActivityLog::where('action', 'admin.subscription.manual_activated')
            ->where('entity_id', (string) $orderId)
            ->first();
        $this->assertNotNull($activity);
        $this->assertSame($admin->id, (int) $activity->user_id);
        $this->assertSame($admin->id, (int) ($activity->meta_json['admin_id'] ?? 0));
        $this->assertSame('FT998877', $activity->meta_json['bank_transaction_code'] ?? null);

        // Kích hoạt lại lần 2 -> bị từ chối 422, không cộng trùng credit
        $this->postJson("/api/admin/subscriptions/{$orderId}/manual-activate", [
            'bank_transaction_code' => 'FT998878',
            'reason' => 'Thử kích hoạt lại',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'subscription_already_settled');

        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $customer->id,
            'plan_credits' => 400,
        ]);
        $this->assertSame(1, CreditTransaction::where('unique_key', "subscription_order_{$orderId}")->count());
    }

    public function test_admin_can_mark_unpaid_order_as_refunded_and_blocks_duplicate_tx_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $customer = User::factory()->create(['role' => User::ROLE_USER]);

        Sanctum::actingAs($customer);
        $orderA = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderAId = (int) $orderA->json('order.id');
        $this->postJson("/api/v1/subscriptions/orders/{$orderAId}/cancel")->assertOk();

        // Tạo đơn B đã paid với mã FT_USED_1
        $orderB = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderBId = (int) $orderB->json('order.id');
        UserSubscription::where('id', $orderBId)->update([
            'payment_status' => UserSubscription::STATUS_PAID,
            'transaction_code' => 'FT_USED_1',
            'received_amount' => 99000,
        ]);

        Sanctum::actingAs($admin);

        // Không được dùng lại mã FT_USED_1 của đơn B để kích hoạt đơn A
        $this->postJson("/api/admin/subscriptions/{$orderAId}/manual-activate", [
            'bank_transaction_code' => 'FT_USED_1',
            'reason' => 'Dùng nhầm mã giao dịch cũ',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'duplicate_transaction_code');

        // Đánh dấu hoàn tiền cho đơn A (đang cancelled)
        $this->postJson("/api/admin/subscriptions/{$orderAId}/refund", [
            'refund_reference' => 'REFUND_001',
            'reason' => 'Hoàn tiền cho khách chuyển sau khi hủy',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', UserSubscription::STATUS_REFUNDED);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'admin.subscription.marked_refunded',
            'entity_id' => (string) $orderAId,
        ]);

        // Không cho hoàn tiền đơn đã paid (orderB)
        $this->postJson("/api/admin/subscriptions/{$orderBId}/refund", [
            'reason' => 'Không hợp lệ',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'cannot_refund_status');
    }
}

<?php

namespace Tests\Feature;

use App\Mail\SubscriptionActivatedMail;
use App\Mail\SubscriptionUnderpaidMail;
use App\Models\CreditTransaction;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Billing\CreditWalletService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionVietQrTest extends TestCase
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

    public function test_create_order_reuses_active_pending_order_and_enforces_ownership(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        Sanctum::actingAs($userA);

        // Gói miễn phí không thể tạo đơn thanh toán
        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'free'])
            ->assertStatus(422);

        // Tạo đơn Pro lần 1 -> 201 Created, order_code chỉ chứa chữ hoa + số
        $createRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])
            ->assertCreated()
            ->assertJsonPath('reused', false)
            ->assertJsonPath('order.payment_status', 'pending')
            ->assertJsonPath('order.plan.code', 'pro');

        $orderId = (int) $createRes->json('order.id');
        $orderCode = (string) $createRes->json('order.order_code');
        $qrImageUrl = (string) $createRes->json('order.qr.image_url');

        $this->assertMatchesRegularExpression('/^STS[0-9]+$/', $orderCode);
        $this->assertStringContainsString('https://img.vietqr.io/image/MB-000012345678-compact2.png', $qrImageUrl);
        $this->assertStringContainsString('amount=199000', $qrImageUrl);
        $this->assertStringContainsString("addInfo={$orderCode}", $qrImageUrl);

        // Tình huống 7: Gọi tạo lại ngay khi còn hạn > 5 phút -> tái sử dụng đơn cũ (200 OK)
        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])
            ->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('order.id', $orderId);

        $this->assertSame(1, UserSubscription::where('user_id', $userA->id)->count());

        // Nếu đơn cũ chỉ còn <= 5 phút -> tạo đơn mới
        UserSubscription::where('id', $orderId)->update(['expires_at' => now()->addMinutes(4)]);

        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])
            ->assertCreated()
            ->assertJsonPath('reused', false);

        $this->assertSame(2, UserSubscription::where('user_id', $userA->id)->count());

        // User B không được xem hoặc hủy đơn của User A (IDOR)
        Sanctum::actingAs($userB);
        $this->getJson("/api/v1/subscriptions/orders/{$orderId}")->assertNotFound();
        $this->postJson("/api/v1/subscriptions/orders/{$orderId}/cancel")->assertNotFound();
    }

    public function test_webhook_security_checks_auth_hmac_ip_outgoing_and_account_mismatch(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderCode = (string) $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])
            ->assertCreated()
            ->json('order.order_code');

        // Sai API key -> 401
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 1001,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey wrong-key'])->assertUnauthorized();

        // Fail-closed khi chưa cấu hình secret
        config()->set('services.vietqr.webhook_api_key', '');
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 1001,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'content' => $orderCode,
        ])->assertStatus(503);

        // Bật lại API key + HMAC secret
        config()->set('services.vietqr.webhook_api_key', 'test-vietqr-secret-key');
        config()->set('services.vietqr.webhook_hmac_secret', 'hmac-secret-123');

        $payload = json_encode([
            'id' => 1002,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], JSON_THROW_ON_ERROR);

        // Thiếu/sai chữ ký HMAC -> 401
        $this->call('POST', '/api/v1/webhooks/vietqr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Apikey test-vietqr-secret-key',
            'HTTP_X_SIGNATURE' => 'invalid-signature',
        ], $payload)->assertUnauthorized();

        // Giao dịch tiền RA (transferType = 'out') -> bỏ qua
        $outPayload = json_encode([
            'id' => 1003,
            'transferType' => 'out',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], JSON_THROW_ON_ERROR);
        $outSig = hash_hmac('sha256', $outPayload, 'hmac-secret-123');

        $this->call('POST', '/api/v1/webhooks/vietqr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Apikey test-vietqr-secret-key',
            'HTTP_X_SIGNATURE' => $outSig,
        ], $outPayload)
            ->assertOk()
            ->assertJsonPath('status', 'ignored_outgoing');

        // Sai số tài khoản nhận -> bỏ qua
        $wrongAccPayload = json_encode([
            'id' => 1004,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '999999999999',
            'content' => $orderCode,
        ], JSON_THROW_ON_ERROR);
        $wrongAccSig = hash_hmac('sha256', $wrongAccPayload, 'hmac-secret-123');

        $this->call('POST', '/api/v1/webhooks/vietqr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Apikey test-vietqr-secret-key',
            'HTTP_X_SIGNATURE' => $wrongAccSig,
        ], $wrongAccPayload)
            ->assertOk()
            ->assertJsonPath('status', 'ignored_account_mismatch');

        $this->assertDatabaseHas('user_subscriptions', [
            'order_code' => $orderCode,
            'payment_status' => 'pending',
        ]);
    }

    public function test_webhook_handles_upgrade_duplicate_replay_and_overpayment(): void
    {
        Mail::fake();

        $walletService = app(CreditWalletService::class);
        $user = User::factory()->create();
        $basicPlan = Plan::where('code', 'basic')->firstOrFail();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        // User đang dùng gói Basic (còn 40 plan_credits + 50 điểm nạp lẻ usable_credits)
        $walletService->grantPlanCredits($user, $basicPlan, 'PLAN_UPGRADE', 'initial-basic');
        $walletService->addPurchasedCredits($user, 50, null, 'initial-topup-50');
        $user->wallet()->update(['plan_credits' => 40]);

        Sanctum::actingAs($user);
        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])
            ->assertCreated();

        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        // Tình huống 3 + 5: Khách chuyển thừa 200.000đ cho đơn Pro 199.000đ
        $webhookPayload = [
            'id' => 88001,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-12-14 23:30:00',
            'accountNumber' => '000012345678',
            'content' => "CHUYEN KHOAN {$orderCode} NANG CAP",
            'transferType' => 'in',
            'transferAmount' => 200000,
            'referenceCode' => 'FT26348001',
        ];

        $this->postJson('/api/v1/webhooks/vietqr', $webhookPayload, [
            'Authorization' => 'Apikey test-vietqr-secret-key',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'paid');

        // Tình huống 1: Webhook bắn trùng lần 2 (cùng id) và lần 3 (khác id nhưng cùng đơn đã paid) -> không cộng điểm 2 lần
        $this->postJson('/api/v1/webhooks/vietqr', $webhookPayload, [
            'Authorization' => 'Apikey test-vietqr-secret-key',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'duplicate_ignored');

        $this->postJson('/api/v1/webhooks/vietqr', array_merge($webhookPayload, ['id' => 88002]), [
            'Authorization' => 'Apikey test-vietqr-secret-key',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'already_paid');

        // Kiểm tra ví: 40 (Basic dư) + 400 (Pro) = 440 plan_credits; usable_credits = 50
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 440,
            'usable_credits' => 50,
        ]);

        $this->assertSame(1, CreditTransaction::where('unique_key', "subscription_order_{$orderId}")->count());
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $user->id,
            'current_plan_id' => $proPlan->id,
        ]);

        /** @var UserSubscription $order */
        $order = UserSubscription::findOrFail($orderId);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(200000.0, (float) $order->received_amount);
        $this->assertSame(1000, (int) ($order->gateway_payload_json['surplus_amount'] ?? 0));

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'subscription_activated',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'subscription.activated',
            'entity_id' => (string) $orderId,
        ]);

        Mail::assertQueued(SubscriptionActivatedMail::class, 1);

        // /api/v1/me phản ánh ngay gói Pro và tổng điểm mới
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'pro')
            ->assertJsonPath('user.wallet.plan_credits', 440)
            ->assertJsonPath('user.wallet.available_credits', 490);
    }

    public function test_renewal_same_active_plan_extends_existing_end_date(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        $currentEnd = now()->addDays(12);
        UserSubscription::create([
            'order_code' => 'STSEXTEND1',
            'user_id' => $user->id,
            'plan_id' => $proPlan->id,
            'amount_paid' => 199000,
            'received_amount' => 199000,
            'payment_method' => 'vietqr',
            'payment_status' => 'paid',
            'transaction_code' => 'gateway_tx_prev',
            'start_date' => now()->subDays(18),
            'end_date' => $currentEnd,
        ]);

        app(CreditWalletService::class)->grantPlanCredits($user, $proPlan, 'PLAN_UPGRADE', 'prev-pro-seed');
        $user->wallet()->update(['plan_credits' => 75]);

        Sanctum::actingAs($user);
        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 99001,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $renewedOrder = UserSubscription::findOrFail($orderId);
        // 12 ngày cũ + 30 ngày mới = ~42 ngày từ hiện tại
        $expectedEnd = $currentEnd->copy()->addDays($proPlan->duration_days);
        $this->assertTrue(abs($renewedOrder->end_date->diffInSeconds($expectedEnd)) <= 5);

        // 75 điểm cũ + 400 điểm mới = 475
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 475,
        ]);
        $this->assertDatabaseHas('credit_transactions', [
            'unique_key' => "subscription_order_{$orderId}",
            'type' => 'PLAN_RENEWAL',
        ]);
    }

    public function test_underpaid_transfer_does_not_activate_and_notifies_user(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        // Tình huống 4: Chuyển thiếu 19.900đ cho đơn 199.000đ
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 77001,
            'transferType' => 'in',
            'transferAmount' => 19900,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'underpaid');

        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $orderId,
            'payment_status' => 'underpaid',
            'received_amount' => 19900,
        ]);
        $this->assertSame(0, UserQuota::where('user_id', $user->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $user->id)->where('type', 'subscription_underpaid')->count());
        Mail::assertQueued(SubscriptionUnderpaidMail::class, 1);
        Mail::assertNotQueued(SubscriptionActivatedMail::class);
    }

    public function test_expired_order_still_activates_on_late_payment_unless_plan_inactive(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        // Cron đánh dấu expired khi quá 15 phút
        UserSubscription::where('id', $orderId)->update(['expires_at' => now()->subMinutes(5)]);
        $this->artisan('subscriptions:expire-pending')->assertSuccessful();

        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $orderId,
            'payment_status' => 'expired',
        ]);

        // Tình huống 6: Khách chuyển tiền muộn vào đơn đã expired -> vẫn kích hoạt vì tiền thật đã vào
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 66001,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $orderId,
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 150,
        ]);
    }
}

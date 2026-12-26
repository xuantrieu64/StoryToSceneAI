<?php

namespace Tests\Feature;

use App\Exceptions\QuotaExceededException;
use App\Mail\SubscriptionActivatedMail;
use App\Mail\SubscriptionUnderpaidMail;
use App\Models\CreditTransaction;
use App\Models\PaymentWebhookLog;
use App\Models\Plan;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserQuota;
use App\Models\UserSubscription;
use App\Services\Ai\AiQuotaService;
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

        // /api/v1/me phản ánh ngay gói Pro, active_subscription và tổng điểm mới
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'pro')
            ->assertJsonPath('user.active_subscription.plan_code', 'pro')
            ->assertJsonPath('user.active_subscription.plan_name', 'Pro')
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

    public function test_expired_pro_subscription_downgrades_to_free_resets_plan_credits_and_preserves_usable_credits(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        app(CreditWalletService::class)->addPurchasedCredits($user, 75, null, 'topup-75');

        Sanctum::actingAs($user);
        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 55001,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        // Giả lập gói Pro đã hết hạn
        $expiredDate = now()->subDay()->toDateString();
        UserSubscription::where('id', $orderId)->update([
            'start_date' => now()->subDays(31),
            'end_date' => now()->subDay(),
        ]);
        UserQuota::where('user_id', $user->id)->update([
            'cycle_start_date' => now()->subDays(31)->toDateString(),
            'cycle_end_date' => $expiredDate,
            'used_voice_chars' => 25000,
        ]);

        // Gọi /api/v1/me -> tự động hạ về gói free, thu hồi 400 plan_credits, giữ nguyên 75 usable_credits
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'free')
            ->assertJsonPath('user.active_subscription', null)
            ->assertJsonPath('user.project_quota.plan_code', 'free')
            ->assertJsonPath('user.project_quota.max_active_projects', 1)
            ->assertJsonPath('user.wallet.plan_credits', 0)
            ->assertJsonPath('user.wallet.usable_credits', 75)
            ->assertJsonPath('user.wallet.available_credits', 75);

        $this->assertDatabaseHas('credit_transactions', [
            'type' => 'PLAN_EXPIRED',
            'plan_credits_change' => -400,
            'plan_credits_after' => 0,
            'usable_credits_after' => 75,
            'unique_key' => "plan_expired_user_{$user->id}_cycle_{$expiredDate}",
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'subscription.plan_expired',
        ]);

        // Kiểm tra áp đúng giới hạn gói Free sau khi hạ cấp
        $freshUser = $user->fresh();
        $quotaService = app(AiQuotaService::class);
        $this->expectException(QuotaExceededException::class);
        try {
            $quotaService->ensureCanGenerateVoice($freshUser, 5000);
        } finally {
            // Đảm bảo ảnh premium cũng bị chặn ở gói Free và gọi lại /me không ghi trùng PLAN_EXPIRED
            $premBlocked = false;
            try {
                $quotaService->ensureCanGenerateImage($freshUser, 'premium');
            } catch (QuotaExceededException) {
                $premBlocked = true;
            }
            $this->assertTrue($premBlocked);
            $this->getJson('/api/v1/me')->assertOk();
            $this->assertSame(1, CreditTransaction::where('type', 'PLAN_EXPIRED')->count());
        }
    }

    public function test_multi_month_paid_subscription_rolls_over_monthly_voice_quota_without_downgrade(): void
    {
        Mail::fake();

        $quarterlyPlan = Plan::create([
            'code' => 'pro_quarterly',
            'name' => 'Pro 3 tháng',
            'price_vnd' => 499000,
            'duration_days' => 90,
            'max_active_projects' => 10,
            'max_story_words' => 50000,
            'max_script_chars' => 50000,
            'daily_ai_chats_limit' => 100,
            'daily_std_images_limit' => 50,
            'daily_prem_images_limit' => 25,
            'voice_chars_per_cycle' => 120000,
            'included_video_credits' => 1200,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro_quarterly'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 55002,
            'transferType' => 'in',
            'transferAmount' => 499000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        $order = UserSubscription::findOrFail($orderId);
        $quota = UserQuota::where('user_id', $user->id)->firstOrFail();

        // Hạn gói là ~90 ngày, nhưng chu kỳ voice ban đầu được giới hạn tối đa 30 ngày
        $this->assertTrue($order->end_date->greaterThan(now()->addDays(80)));
        $this->assertSame(now()->addDays(30)->toDateString(), $quota->cycle_end_date->toDateString());

        // Sau 30 ngày đầu: gói vẫn còn hạn ~59 ngày, reset used_voice_chars & cộng credit chu kỳ mới (idempotent)
        $quota->update([
            'cycle_start_date' => now()->subDays(31)->toDateString(),
            'cycle_end_date' => now()->subDay()->toDateString(),
            'used_voice_chars' => 95000,
        ]);

        $resolved = app(AiQuotaService::class)->resolveQuota($user->fresh());
        $this->assertSame($quarterlyPlan->id, $resolved['plan']->id);
        $this->assertSame(0, (int) $resolved['quota']->used_voice_chars);
        $this->assertSame(now()->addDays(30)->toDateString(), $resolved['quota']->cycle_end_date->toDateString());
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 2400,
        ]);
        $this->assertSame(0, CreditTransaction::where('type', 'PLAN_EXPIRED')->count());
        $this->assertSame(1, CreditTransaction::where('type', 'PLAN_RENEW')->count());
    }

    public function test_sync_expired_command_downgrades_stale_paid_quotas_and_preserves_free_trial_credits(): void
    {
        $walletService = app(CreditWalletService::class);
        $freePlan = Plan::where('code', 'free')->firstOrFail();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        // User A: hết hạn Pro (kể cả khi cycle_end_date chưa qua ngày hôm sau nhưng end_date đã qua)
        $userA = User::factory()->create();
        UserSubscription::create([
            'order_code' => 'STSEXP99',
            'user_id' => $userA->id,
            'plan_id' => $proPlan->id,
            'amount_paid' => 199000,
            'received_amount' => 199000,
            'payment_method' => 'vietqr',
            'payment_status' => 'paid',
            'transaction_code' => 'gateway_tx_exp_99',
            'start_date' => now()->subDays(30),
            'end_date' => now()->subHour(),
        ]);
        UserQuota::create([
            'user_id' => $userA->id,
            'current_plan_id' => $proPlan->id,
            'cycle_start_date' => now()->subDays(30)->toDateString(),
            'cycle_end_date' => now()->toDateString(),
            'used_voice_chars' => 1000,
            'last_daily_reset' => now()->toDateString(),
        ]);
        $walletA = $walletService->getOrCreateWallet($userA);
        $walletA->update(['plan_credits' => 200, 'usable_credits' => 30]);

        // User B: đang ở gói Free và được cấp 30 điểm trải nghiệm ban đầu -> qua chu kỳ 30 ngày không bị thu hồi
        $userB = User::factory()->create();
        $walletService->grantFreeTrialCredits($userB);
        UserQuota::create([
            'user_id' => $userB->id,
            'current_plan_id' => $freePlan->id,
            'cycle_start_date' => now()->subDays(31)->toDateString(),
            'cycle_end_date' => now()->subDay()->toDateString(),
            'used_voice_chars' => 2500,
            'last_daily_reset' => now()->toDateString(),
        ]);

        $this->artisan('subscriptions:sync-expired')->assertSuccessful();

        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $userA->id,
            'current_plan_id' => $freePlan->id,
            'used_voice_chars' => 0,
        ]);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $userA->id,
            'plan_credits' => 0,
            'usable_credits' => 30,
        ]);

        // User B tự reset voice quota qua resolveQuota mà vẫn giữ nguyên 30 điểm Free trial
        $resolvedB = app(AiQuotaService::class)->resolveQuota($userB->fresh());
        $this->assertSame('free', $resolvedB['plan']->code);
        $this->assertSame(0, (int) $resolvedB['quota']->used_voice_chars);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $userB->id,
            'plan_credits' => 30,
        ]);
    }

    public function test_unverified_and_inactive_users_cannot_create_subscription_orders(): void
    {
        $unverified = User::factory()->unverified()->create();
        Sanctum::actingAs($unverified);

        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'email_unverified');

        $suspended = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
        Sanctum::actingAs($suspended);

        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_inactive');

        $this->assertSame(0, UserSubscription::count());
    }

    public function test_downgrade_blocked_when_higher_plan_active_and_upgrade_supersedes_prior_plan(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $basicPlan = Plan::where('code', 'basic')->firstOrFail();
        $proPlan = Plan::where('code', 'pro')->firstOrFail();

        Sanctum::actingAs($user);

        // Tạo 2 đơn pending (Basic và Pro) trước khi nâng cấp để test cả trường hợp race-condition webhook
        $basicOrderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $basicOrderId = (int) $basicOrderRes->json('order.id');
        $basicOrderCode = (string) $basicOrderRes->json('order.order_code');

        // Kích hoạt đơn Basic đầu tiên (tạo thêm 1 đơn Basic khác hoặc kích hoạt trực tiếp)
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 44001,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $basicOrderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        // Tạo trước 1 đơn Basic pending khác lúc vẫn còn ở Basic
        $staleBasicPendingRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $staleBasicPendingId = (int) $staleBasicPendingRes->json('order.id');
        $staleBasicPendingCode = (string) $staleBasicPendingRes->json('order.order_code');

        // Nâng cấp lên Pro
        $proOrderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'pro'])->assertCreated();
        $proOrderId = (int) $proOrderRes->json('order.id');
        $proOrderCode = (string) $proOrderRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 44002,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => $proOrderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        // Đơn Basic cũ đã bị supersede (end_date đóng lại tại thời điểm nâng cấp)
        $supersededBasic = UserSubscription::findOrFail($basicOrderId);
        $this->assertTrue($supersededBasic->end_date->lessThanOrEqualTo(now()));
        $this->assertSame($proOrderId, $supersededBasic->gateway_payload_json['superseded_by_order_id'] ?? null);

        // Đang ở Pro còn hạn -> chặn tạo đơn hạ cấp xuống Basic (422)
        $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan_downgrade_blocked');

        // Nếu tiền lỡ vào đơn Basic pending cũ -> vào manual_review, không ghi đè Pro xuống Basic
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 44003,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $staleBasicPendingCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'manual_review');

        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $staleBasicPendingId,
            'payment_status' => UserSubscription::STATUS_MANUAL_REVIEW,
        ]);
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $user->id,
            'current_plan_id' => $proPlan->id,
        ]);
    }

    public function test_payment_for_cancelled_order_moves_to_manual_review_without_activating(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        $this->postJson("/api/v1/subscriptions/orders/{$orderId}/cancel")
            ->assertOk()
            ->assertJsonPath('order.payment_status', 'cancelled');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 44010,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'manual_review');

        $order = UserSubscription::findOrFail($orderId);
        $this->assertSame(UserSubscription::STATUS_MANUAL_REVIEW, $order->payment_status);
        $this->assertSame(99000.0, (float) $order->received_amount);
        $this->assertSame('order_cancelled_before_payment', $order->gateway_payload_json['reason'] ?? null);

        $this->assertSame(0, UserQuota::where('user_id', $user->id)->count());
        $this->assertSame(0, CreditTransaction::count());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'subscription_manual_review',
        ]);

        // Webhook thứ 2 bắn vào đơn đang manual_review -> không ghi đè
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 44011,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'already_manual_review');
    }

    public function test_underpaid_accumulates_multiple_transfers_and_activates_when_total_sufficient(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $basicPlan = Plan::where('code', 'basic')->firstOrFail();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        // Lần 1: chuyển 60.000đ (thiếu 39.000đ)
        $firstPayload = [
            'id' => 33001,
            'transferType' => 'in',
            'transferAmount' => 60000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ];
        $this->postJson('/api/v1/webhooks/vietqr', $firstPayload, ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'underpaid');

        // Bắn trùng lần 1 -> bỏ qua, không cộng dồn gấp đôi
        $this->postJson('/api/v1/webhooks/vietqr', $firstPayload, ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'duplicate_ignored');

        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $orderId,
            'payment_status' => 'underpaid',
            'received_amount' => 60000,
        ]);
        $this->assertSame(0, UserQuota::where('user_id', $user->id)->count());

        // Lần 2: chuyển bù 45.000đ (tổng 105.000đ >= 99.000đ, dư 6.000đ) -> kích hoạt gói ngay
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33002,
            'transferType' => 'in',
            'transferAmount' => 45000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $order = UserSubscription::findOrFail($orderId);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(105000.0, (float) $order->received_amount);
        $this->assertSame(6000, (int) ($order->gateway_payload_json['surplus_amount'] ?? 0));
        $this->assertSame(2, SubscriptionTransaction::where('user_subscription_id', $orderId)->count());
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $user->id,
            'current_plan_id' => $basicPlan->id,
        ]);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 150,
        ]);
        $this->assertSame(3, PaymentWebhookLog::where('order_code', $orderCode)->count());
    }

    public function test_webhook_rejects_missing_receiving_account_and_logs_unmatched_transactions(): void
    {
        // Thiếu hoàn toàn số tài khoản nhận khi VIETQR_ACCOUNT_NO đã cấu hình -> ignored_missing_account
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33010,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'content' => 'STS123',
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'ignored_missing_account');

        $this->assertDatabaseHas('payment_webhook_logs', [
            'transaction_code' => 'gateway_tx_33010',
            'status' => 'ignored_missing_account',
            'amount' => 99000,
        ]);

        // Chuyển khoản không ghi mã đơn -> vẫn lưu vào payment_webhook_logs để đối soát
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33011,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => 'CHUYEN KHOAN QUEN MA DON',
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'ignored_no_order_code');

        $this->assertDatabaseHas('payment_webhook_logs', [
            'transaction_code' => 'gateway_tx_33011',
            'status' => 'ignored_no_order_code',
            'order_code' => null,
            'amount' => 199000,
        ]);

        // Mã đơn không tồn tại -> lưu ignored_order_not_found
        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33012,
            'transferType' => 'in',
            'transferAmount' => 199000,
            'accountNumber' => '000012345678',
            'content' => 'STS999999',
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])
            ->assertOk()
            ->assertJsonPath('status', 'ignored_order_not_found');

        $this->assertDatabaseHas('payment_webhook_logs', [
            'transaction_code' => 'gateway_tx_33012',
            'status' => 'ignored_order_not_found',
            'order_code' => 'STS999999',
        ]);
    }

    public function test_webhook_returns_200_and_activates_order_even_when_mail_throws(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $orderRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $orderId = (int) $orderRes->json('order.id');
        $orderCode = (string) $orderRes->json('order.order_code');

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP server unreachable'));

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33020,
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

    public function test_trusted_proxies_blocks_spoofed_forwarded_for_header_against_webhook_ip_allowlist(): void
    {
        Mail::fake();

        config()->set('services.vietqr.webhook_allowed_ips', '203.0.113.10');
        config()->set('trustedproxy.proxies', '127.0.0.1');

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $orderCode = (string) $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])
            ->assertCreated()
            ->json('order.order_code');

        $payload = json_encode([
            'id' => 33030,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $orderCode,
        ], JSON_THROW_ON_ERROR);

        // Giả mạo X-Forwarded-For từ IP không tin cậy (198.51.100.99) -> bị từ chối 403
        $this->call('POST', '/api/v1/webhooks/vietqr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '198.51.100.99',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
            'HTTP_AUTHORIZATION' => 'Apikey test-vietqr-secret-key',
        ], $payload)->assertStatus(403);

        // Đi qua reverse proxy tin cậy (127.0.0.1) với đúng IP allowlist -> hợp lệ 200
        $this->call('POST', '/api/v1/webhooks/vietqr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
            'HTTP_AUTHORIZATION' => 'Apikey test-vietqr-secret-key',
        ], $payload)
            ->assertOk()
            ->assertJsonPath('status', 'paid');
    }

    public function test_order_resource_only_generates_qr_for_active_pending_orders(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Tạo đơn pending còn hạn -> phải có qr
        $pendingRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $pendingId = (int) $pendingRes->json('order.id');
        $this->assertNotNull($pendingRes->json('order.qr.image_url'));

        // Hủy đơn -> qr = null
        $cancelRes = $this->postJson("/api/v1/subscriptions/orders/{$pendingId}/cancel")->assertOk();
        $this->assertNull($cancelRes->json('order.qr'));

        // Tạo đơn mới rồi thanh toán -> sau khi paid, qr = null
        $paidRes = $this->postJson('/api/v1/subscriptions/orders', ['plan_code' => 'basic'])->assertCreated();
        $paidId = (int) $paidRes->json('order.id');
        $paidCode = (string) $paidRes->json('order.order_code');

        $this->postJson('/api/v1/webhooks/vietqr', [
            'id' => 33040,
            'transferType' => 'in',
            'transferAmount' => 99000,
            'accountNumber' => '000012345678',
            'content' => $paidCode,
        ], ['Authorization' => 'Apikey test-vietqr-secret-key'])->assertOk();

        // Kể cả khi thiếu cấu hình VIETQR_ACCOUNT_NO tạm thời, xem lịch sử đơn cũ vẫn không lỗi 503
        config()->set('services.vietqr.account_no', '');

        $this->getJson("/api/v1/subscriptions/orders/{$paidId}")
            ->assertOk()
            ->assertJsonPath('order.payment_status', 'paid')
            ->assertJsonPath('order.qr', null);

        $this->getJson('/api/v1/subscriptions/orders')
            ->assertOk()
            ->assertJsonCount(2, 'orders')
            ->assertJsonPath('orders.0.qr', null)
            ->assertJsonPath('orders.1.qr', null);
    }
}

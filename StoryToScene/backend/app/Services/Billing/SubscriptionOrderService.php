<?php

namespace App\Services\Billing;

use App\Mail\SubscriptionActivatedMail;
use App\Mail\SubscriptionUnderpaidMail;
use App\Models\ActivityLog;
use App\Models\PaymentWebhookLog;
use App\Models\Plan;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SubscriptionOrderService
{
    public const PAYMENT_METHOD_VIETQR = 'vietqr';

    private const REUSE_MIN_TTL_MINUTES = 5;

    public function __construct(
        private readonly CreditWalletService $creditWalletService,
        private readonly ?CreditPurchaseService $creditPurchaseService = null,
    ) {}

    /**
     * Tạo đơn hàng VietQR mới hoặc trả về đơn `pending` còn hạn > 5 phút của cùng user & gói (chống spam).
     *
     * @return array{order: UserSubscription, reused: bool}
     */
    public function createOrReuseOrder(User $user, string $planCode, ?string $ipAddress = null): array
    {
        if ($user->trashed() || ! $user->isActive()) {
            throw new SubscriptionOrderException(
                'account_inactive',
                __('Tài khoản của bạn hiện không ở trạng thái hoạt động nên không thể tạo đơn thanh toán.'),
                403
            );
        }

        if ($user->email_verified_at === null) {
            throw new SubscriptionOrderException(
                'email_unverified',
                __('Vui lòng xác minh email trước khi thực hiện thanh toán gói dịch vụ.'),
                403
            );
        }

        $normalizedCode = strtolower(trim($planCode));

        /** @var Plan|null $plan */
        $plan = Plan::query()
            ->whereRaw('LOWER(code) = ?', [$normalizedCode])
            ->first();

        if ($plan === null || ! $plan->is_active) {
            throw new SubscriptionOrderException(
                'plan_unavailable',
                __('Gói dịch vụ không tồn tại hoặc hiện đã ngừng kinh doanh.'),
                422
            );
        }

        if ((float) $plan->price_vnd <= 0) {
            throw new SubscriptionOrderException(
                'free_plan_no_payment',
                __('Gói miễn phí không cần thanh toán.'),
                422
            );
        }

        $this->ensureVietQrConfigured();

        $ttlMinutes = max(5, (int) config('services.vietqr.order_ttl_minutes', 15));
        $prefix = $this->normalizedOrderPrefix();

        return Cache::lock("subscription_order:user:{$user->id}", 10)->block(5, function () use ($user, $plan, $ttlMinutes, $prefix, $ipAddress): array {
            return DB::transaction(function () use ($user, $plan, $ttlMinutes, $prefix, $ipAddress): array {
                $this->ensureNoActiveHigherTierPlan($user, $plan);

                $reuseThreshold = now()->addMinutes(self::REUSE_MIN_TTL_MINUTES);

                // Tình huống 7: Tái sử dụng đơn pending cùng gói, cùng đơn giá, còn hạn > 5 phút
                /** @var UserSubscription|null $existing */
                $existing = UserSubscription::query()
                    ->where('user_id', $user->id)
                    ->where('plan_id', $plan->id)
                    ->where('payment_method', self::PAYMENT_METHOD_VIETQR)
                    ->where('payment_status', UserSubscription::STATUS_PENDING)
                    ->where('expires_at', '>', $reuseThreshold)
                    ->where('amount_paid', $plan->price_vnd)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->setRelation('plan', $plan);

                    return [
                        'order' => $existing,
                        'reused' => true,
                    ];
                }

                $tempOrderCode = 'TMP'.strtoupper(Str::random(20));

                /** @var UserSubscription $order */
                $order = UserSubscription::create([
                    'order_code' => $tempOrderCode,
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'amount_paid' => $plan->price_vnd,
                    'received_amount' => 0,
                    'payment_method' => self::PAYMENT_METHOD_VIETQR,
                    'payment_status' => UserSubscription::STATUS_PENDING,
                    'expires_at' => now()->addMinutes($ttlMinutes),
                ]);

                // Chỉ dùng chữ hoa + số (không dấu gạch ngang/ký tự đặc biệt) để app ngân hàng không cắt mất mã
                $orderCode = $prefix.$order->id;
                $order->update(['order_code' => $orderCode]);
                $order->setRelation('plan', $plan);

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'subscription.order_created',
                    'entity_name' => 'user_subscriptions',
                    'entity_id' => (string) $order->id,
                    'ip_address' => $ipAddress,
                    'meta_json' => [
                        'order_code' => $orderCode,
                        'plan_code' => $plan->code,
                        'amount_paid' => (float) $order->amount_paid,
                    ],
                ]);

                return [
                    'order' => $order->fresh(['plan']),
                    'reused' => false,
                ];
            });
        });
    }

    public function getOrderForUser(User $user, int $orderId): UserSubscription
    {
        $order = UserSubscription::query()
            ->with('plan')
            ->where('id', $orderId)
            ->where('user_id', $user->id)
            ->first();

        if ($order === null) {
            throw new SubscriptionOrderException(
                'subscription_order_not_found',
                __('Không tìm thấy đơn hàng thanh toán.'),
                404
            );
        }

        return $order;
    }

    /**
     * @return Collection<int, UserSubscription>
     */
    public function listOrdersForUser(User $user, int $limit = 20): Collection
    {
        return UserSubscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 50)))
            ->get();
    }

    public function cancelOrderForUser(User $user, int $orderId, ?string $ipAddress = null): UserSubscription
    {
        return DB::transaction(function () use ($user, $orderId, $ipAddress): UserSubscription {
            /** @var UserSubscription|null $order */
            $order = UserSubscription::query()
                ->with('plan')
                ->where('id', $orderId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new SubscriptionOrderException(
                    'subscription_order_not_found',
                    __('Không tìm thấy đơn hàng thanh toán.'),
                    404
                );
            }

            if ($order->payment_status !== UserSubscription::STATUS_PENDING) {
                throw new SubscriptionOrderException(
                    'subscription_order_cannot_cancel',
                    __('Chỉ có thể hủy đơn hàng đang ở trạng thái chờ thanh toán.'),
                    422
                );
            }

            $order->update([
                'payment_status' => UserSubscription::STATUS_CANCELLED,
            ]);

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'subscription.order_cancelled',
                'entity_name' => 'user_subscriptions',
                'entity_id' => (string) $order->id,
                'ip_address' => $ipAddress,
                'meta_json' => [
                    'order_code' => $order->order_code,
                ],
            ]);

            return $order->fresh(['plan']);
        });
    }

    /**
     * Tạo URL ảnh VietQR động (img.vietqr.io) + thông tin chuyển khoản thủ công.
     *
     * @return array{
     *   image_url: string,
     *   bank_id: string,
     *   bank_name: string,
     *   account_no: string,
     *   account_name: string,
     *   transfer_content: string,
     *   amount: int
     * }
     */
    public function buildQrData(UserSubscription $order): array
    {
        $config = $this->ensureVietQrConfigured();
        $amount = max(0, (int) round((float) $order->amount_paid));

        $baseUrl = sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png',
            rawurlencode($config['bank_id']),
            rawurlencode($config['account_no']),
            rawurlencode($config['template'])
        );

        $query = http_build_query(
            array_filter([
                'amount' => $amount,
                'addInfo' => $order->order_code,
                'accountName' => $config['account_name'] !== '' ? $config['account_name'] : null,
            ], static fn ($value) => $value !== null),
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        return [
            'image_url' => $baseUrl.'?'.$query,
            'bank_id' => $config['bank_id'],
            'bank_name' => $config['bank_name'],
            'account_no' => $config['account_no'],
            'account_name' => $config['account_name'],
            'transfer_content' => $order->order_code,
            'amount' => $amount,
        ];
    }

    /**
     * Xử lý IPN Webhook từ SePay / Casso với xác thực bảo mật, chống trùng và đối soát số tiền.
     *
     * @return array{success: bool, status: string, results?: array<int, array<string, mixed>>}
     */
    public function handleVietQrWebhook(Request $request): array
    {
        $this->verifyWebhookAuthenticity($request);

        $payload = $request->json()->all();
        if ($payload === [] && $request->all() !== []) {
            $payload = $request->all();
        }

        $transactions = $this->extractTransactionsFromPayload($payload);
        if ($transactions === []) {
            return ['success' => true, 'status' => 'empty_payload'];
        }

        $results = [];
        foreach ($transactions as $tx) {
            if (! is_array($tx)) {
                continue;
            }
            $results[] = $this->processSingleTransaction($tx, $request->ip());
        }

        $primaryStatus = count($results) === 1
            ? ($results[0]['status'] ?? 'processed')
            : 'batch_processed';

        return [
            'success' => true,
            'status' => $primaryStatus,
            'results' => $results,
        ];
    }

    /**
     * Đánh dấu hết hạn cho các đơn `pending` quá `expires_at` (chạy định kỳ bằng Cron).
     */
    public function expireStalePendingOrders(): int
    {
        return UserSubscription::query()
            ->where('payment_status', UserSubscription::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update([
                'payment_status' => UserSubscription::STATUS_EXPIRED,
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array{status: string, order_code?: string}
     */
    private function processSingleTransaction(array $tx, ?string $ipAddress): array
    {
        $sanitizedPayload = $this->sanitizeWebhookPayload($tx);
        $transferAmount = $this->extractTransferAmount($tx);
        $orderCode = $this->extractOrderCode($tx);
        $transactionCode = $this->buildGatewayTransactionCode($tx);

        // 1. Chỉ xử lý giao dịch tiền VÀO ('in')
        if (! $this->isIncomingTransaction($tx)) {
            $result = ['status' => 'ignored_outgoing'];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $orderCode, null, $transferAmount, $result['status']);

            return $result;
        }

        if ($transferAmount <= 0) {
            $result = ['status' => 'ignored_invalid_amount'];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $orderCode, null, $transferAmount, $result['status']);

            return $result;
        }

        // 2. Xác minh số tài khoản nhận khớp cấu hình hệ thống (nếu đã cấu hình VIETQR_ACCOUNT_NO thì bắt buộc payload phải có STK khớp)
        $accountError = $this->validateReceivingAccount($tx);
        if ($accountError !== null) {
            Log::warning('VietQR webhook ignored: receiving account check failed.', [
                'status' => $accountError,
                'ip' => $ipAddress,
            ]);

            $result = ['status' => $accountError];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $orderCode, null, $transferAmount, $result['status']);

            return $result;
        }

        // 3. Trích xuất mã đơn gói tháng (STS...) hoặc mã đơn nạp lẻ Credit (TOP...)
        $topupCode = $this->extractTopupOrderCode($tx);
        if ($orderCode === null && $topupCode !== null) {
            $topupResult = ($this->creditPurchaseService ?? app(CreditPurchaseService::class))->processWebhookTransaction(
                $sanitizedPayload,
                $transactionCode,
                $topupCode,
                $transferAmount,
                $ipAddress
            );
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $topupCode, null, $transferAmount, $topupResult['status']);

            return $topupResult;
        }

        if ($orderCode === null) {
            $result = ['status' => 'ignored_no_order_code'];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, null, null, $transferAmount, $result['status']);

            return $result;
        }

        // 4. Fast-path chống trùng theo transaction_code (Tình huống 1)
        if ($this->isDuplicateTransactionCode($transactionCode)) {
            $result = ['status' => 'duplicate_ignored', 'order_code' => $orderCode];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $orderCode, null, $transferAmount, $result['status']);

            return $result;
        }

        /** @var UserSubscription|null $orderPreview */
        $orderPreview = UserSubscription::query()
            ->select(['id', 'user_id', 'order_code'])
            ->where('order_code', $orderCode)
            ->first();

        if ($orderPreview === null) {
            $result = ['status' => 'ignored_order_not_found', 'order_code' => $orderCode];
            $this->recordWebhookLog($tx, $sanitizedPayload, $ipAddress, $transactionCode, $orderCode, null, $transferAmount, $result['status']);

            return $result;
        }

        $result = Cache::lock("vietqr_tx:{$transactionCode}", 10)->block(5, function () use ($orderPreview, $transactionCode, $transferAmount, $sanitizedPayload, $ipAddress): array {
            return $this->creditWalletService->withUserWalletLock($orderPreview->user_id, function () use ($orderPreview, $transactionCode, $transferAmount, $sanitizedPayload, $ipAddress): array {
                // Re-check chống trùng bên trong khóa
                if ($this->isDuplicateTransactionCode($transactionCode)) {
                    return ['status' => 'duplicate_ignored', 'order_code' => $orderPreview->order_code];
                }

                /** @var UserSubscription $order */
                $order = UserSubscription::query()
                    ->where('id', $orderPreview->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Tình huống 1: Đã paid rồi thì bỏ qua ngay và trả về 200
                if ($order->payment_status === UserSubscription::STATUS_PAID) {
                    return ['status' => 'already_paid', 'order_code' => $order->order_code];
                }

                if ($order->payment_status === UserSubscription::STATUS_MANUAL_REVIEW) {
                    return ['status' => 'already_manual_review', 'order_code' => $order->order_code];
                }

                /** @var User $user */
                $user = User::query()->lockForUpdate()->findOrFail($order->user_id);
                /** @var Plan|null $plan */
                $plan = Plan::query()->find($order->plan_id);

                $expectedAmount = round((float) $order->amount_paid, 2);
                $incomingAmount = round($transferAmount, 2);

                // Đơn đã bị hủy trước khi tiền về -> chuyển đối soát thủ công, không tự kích hoạt đè
                if ($order->payment_status === UserSubscription::STATUS_CANCELLED) {
                    return $this->markManualReview(
                        $order,
                        $user,
                        $plan,
                        $transactionCode,
                        $incomingAmount,
                        $sanitizedPayload,
                        $ipAddress,
                        reason: 'order_cancelled_before_payment',
                        notificationMessage: sprintf(
                            'Hệ thống đã nhận %s đ cho đơn %s nhưng đơn này đã bị hủy trước đó. Vui lòng liên hệ hỗ trợ để được kích hoạt hoặc hoàn tiền.',
                            number_format((int) round($incomingAmount), 0, ',', '.'),
                            $order->order_code
                        )
                    );
                }

                // Tình huống 6: Đơn hết hạn nhưng gói đã ngừng kinh doanh -> đưa đối soát thủ công
                if ($plan === null || ! $plan->is_active) {
                    return $this->markManualReview(
                        $order,
                        $user,
                        $plan,
                        $transactionCode,
                        $incomingAmount,
                        $sanitizedPayload,
                        $ipAddress
                    );
                }

                // Nếu trong lúc chờ thanh toán user đã kịp kích hoạt gói cao hơn còn hạn -> đưa đơn thấp hơn vào manual_review tránh ghi đè hạ cấp
                $activeHigherSub = $this->findActiveHigherTierSubscription($user, $plan);
                if ($activeHigherSub !== null) {
                    return $this->markManualReview(
                        $order,
                        $user,
                        $plan,
                        $transactionCode,
                        $incomingAmount,
                        $sanitizedPayload,
                        $ipAddress,
                        reason: 'downgrade_conflict',
                        notificationMessage: sprintf(
                            'Hệ thống đã nhận %s đ cho đơn %s (gói %s), nhưng tài khoản hiện đang có gói %s còn hiệu lực. Vui lòng liên hệ hỗ trợ để đối soát.',
                            number_format((int) round($incomingAmount), 0, ',', '.'),
                            $order->order_code,
                            $plan->name,
                            $activeHigherSub->plan?->name ?? 'cao hơn'
                        )
                    );
                }

                // Ghi nhận giao dịch con & cộng dồn số tiền nhận được cho cùng đơn hàng (hỗ trợ chuyển bù khi underpaid)
                $hadPriorChildTransactions = SubscriptionTransaction::where('user_subscription_id', $order->id)->exists();

                SubscriptionTransaction::create([
                    'user_subscription_id' => $order->id,
                    'transaction_code' => $transactionCode,
                    'amount' => $incomingAmount,
                    'gateway_payload_json' => $sanitizedPayload,
                    'ip_address' => $ipAddress,
                    'received_at' => now(),
                ]);

                $totalReceived = $hadPriorChildTransactions
                    ? round((float) SubscriptionTransaction::where('user_subscription_id', $order->id)->sum('amount'), 2)
                    : round((float) $order->received_amount + $incomingAmount, 2);

                // Tình huống 4: Tổng tiền nhận vẫn THIẾU -> giữ/cập nhật underpaid, KHÔNG kích hoạt gói
                if ($totalReceived < $expectedAmount) {
                    return $this->markUnderpaid(
                        $order,
                        $user,
                        $plan,
                        $transactionCode,
                        $expectedAmount,
                        $totalReceived,
                        $sanitizedPayload,
                        $ipAddress,
                        $incomingAmount
                    );
                }

                // Tình huống 2, 3, 5, 6 (hoặc vừa chuyển bù đủ tiền): Tổng nhận >= giá đơn -> kích hoạt / gia hạn gói
                return $this->activatePaidOrder(
                    $order,
                    $user,
                    $plan,
                    $transactionCode,
                    $expectedAmount,
                    $totalReceived,
                    $sanitizedPayload,
                    $ipAddress
                );
            });
        });

        $this->recordWebhookLog(
            $tx,
            $sanitizedPayload,
            $ipAddress,
            $transactionCode,
            $orderCode,
            $orderPreview->id,
            $transferAmount,
            $result['status']
        );

        return $result;
    }

    /**
     * @param  array<string, mixed>  $sanitizedPayload
     * @return array{status: string, order_code: string}
     */
    private function markUnderpaid(
        UserSubscription $order,
        User $user,
        ?Plan $plan,
        string $transactionCode,
        float $expectedAmount,
        float $receivedAmount,
        array $sanitizedPayload,
        ?string $ipAddress,
        ?float $lastTransferAmount = null
    ): array {
        $shortfall = max(0, round($expectedAmount - $receivedAmount, 2));
        $existingHistory = is_array($order->gateway_payload_json) ? $order->gateway_payload_json : [];

        $order->update([
            'payment_status' => UserSubscription::STATUS_UNDERPAID,
            'received_amount' => $receivedAmount,
            'transaction_code' => $transactionCode,
            'gateway_payload_json' => array_merge($existingHistory, [
                'last_transaction' => $sanitizedPayload,
                'last_transfer_amount' => $lastTransferAmount ?? $receivedAmount,
                'shortfall_amount' => $shortfall,
                'reconciled_at' => now()->toIso8601String(),
            ]),
        ]);

        $planName = $plan?->name ?? 'Dịch vụ';

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'subscription_underpaid',
            'title' => "Đơn {$order->order_code} chuyển khoản thiếu tiền",
            'message' => sprintf(
                'Hệ thống đã nhận tổng cộng %s đ cho đơn %s (gói %s), còn thiếu %s đ so với %s đ. Bạn có thể chuyển bù đúng phần còn thiếu với nội dung %s hoặc liên hệ hỗ trợ.',
                number_format((int) round($receivedAmount), 0, ',', '.'),
                $order->order_code,
                $planName,
                number_format((int) round($shortfall), 0, ',', '.'),
                number_format((int) round($expectedAmount), 0, ',', '.'),
                $order->order_code
            ),
            'data_json' => [
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'expected_amount' => $expectedAmount,
                'received_amount' => $receivedAmount,
                'shortfall_amount' => $shortfall,
            ],
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'subscription.underpaid',
            'entity_name' => 'user_subscriptions',
            'entity_id' => (string) $order->id,
            'ip_address' => $ipAddress,
            'meta_json' => [
                'order_code' => $order->order_code,
                'expected_amount' => $expectedAmount,
                'received_amount' => $receivedAmount,
                'last_transfer_amount' => $lastTransferAmount ?? $receivedAmount,
                'shortfall_amount' => $shortfall,
                'transaction_code' => $transactionCode,
            ],
        ]);

        DB::afterCommit(static function () use ($user, $planName, $order, $expectedAmount, $receivedAmount, $shortfall): void {
            try {
                Mail::to($user->email)->queue(new SubscriptionUnderpaidMail(
                    recipientName: $user->full_name ?: $user->email,
                    planName: $planName,
                    orderCode: $order->order_code,
                    expectedAmount: (int) round($expectedAmount),
                    receivedAmount: (int) round($receivedAmount),
                    shortfallAmount: (int) round($shortfall),
                ));
            } catch (\Throwable $e) {
                Log::warning('Không gửi được email thông báo chuyển thiếu tiền.', [
                    'order_code' => $order->order_code,
                    'error' => $e->getMessage(),
                ]);
            }
        });

        return ['status' => UserSubscription::STATUS_UNDERPAID, 'order_code' => $order->order_code];
    }

    /**
     * @param  array<string, mixed>  $sanitizedPayload
     * @return array{status: string, order_code: string}
     */
    private function markManualReview(
        UserSubscription $order,
        User $user,
        ?Plan $plan,
        string $transactionCode,
        float $receivedAmount,
        array $sanitizedPayload,
        ?string $ipAddress,
        string $reason = 'plan_inactive_or_missing',
        ?string $notificationMessage = null
    ): array {
        $existingHistory = is_array($order->gateway_payload_json) ? $order->gateway_payload_json : [];

        $order->update([
            'payment_status' => UserSubscription::STATUS_MANUAL_REVIEW,
            'received_amount' => $receivedAmount,
            'transaction_code' => $transactionCode,
            'gateway_payload_json' => array_merge($existingHistory, [
                'last_transaction' => $sanitizedPayload,
                'reason' => $reason,
                'reconciled_at' => now()->toIso8601String(),
            ]),
        ]);

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'subscription_manual_review',
            'title' => "Đơn {$order->order_code} cần hỗ trợ đối soát",
            'message' => $notificationMessage ?? sprintf(
                'Hệ thống đã nhận %s đ cho đơn %s nhưng gói %s hiện không còn mở bán. Vui lòng liên hệ hỗ trợ để được hoàn tiền hoặc chuyển đổi gói.',
                number_format((int) round($receivedAmount), 0, ',', '.'),
                $order->order_code,
                $plan?->name ?? ''
            ),
            'data_json' => [
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'received_amount' => $receivedAmount,
                'reason' => $reason,
            ],
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'subscription.manual_review',
            'entity_name' => 'user_subscriptions',
            'entity_id' => (string) $order->id,
            'ip_address' => $ipAddress,
            'meta_json' => [
                'order_code' => $order->order_code,
                'received_amount' => $receivedAmount,
                'transaction_code' => $transactionCode,
                'reason' => $reason,
            ],
        ]);

        return ['status' => UserSubscription::STATUS_MANUAL_REVIEW, 'order_code' => $order->order_code];
    }

    /**
     * @param  array<string, mixed>  $sanitizedPayload
     * @return array{status: string, order_code: string}
     */
    private function activatePaidOrder(
        UserSubscription $order,
        User $user,
        Plan $plan,
        string $transactionCode,
        float $expectedAmount,
        float $receivedAmount,
        array $sanitizedPayload,
        ?string $ipAddress
    ): array {
        $now = CarbonImmutable::now();
        $durationDays = max(1, (int) ($plan->duration_days ?: 30));

        // Tìm gói trả phí đang còn hiệu lực của user (nếu có) để phân biệt Gia hạn (Tình huống 2) vs Nâng cấp (Tình huống 3)
        /** @var UserSubscription|null $activePaidSamePlan */
        $activePaidSamePlan = UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('id', '!=', $order->id)
            ->where('plan_id', $plan->id)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->whereNotNull('end_date')
            ->where('end_date', '>', $now)
            ->orderByDesc('end_date')
            ->lockForUpdate()
            ->first();

        $isRenewal = $activePaidSamePlan !== null;
        $newStartDate = $now;
        $newEndDate = $isRenewal
            ? CarbonImmutable::instance($activePaidSamePlan->end_date)->addDays($durationDays)
            : $now->addDays($durationDays);

        // Tình huống 5: Chuyển khoản thừa tiền -> vẫn kích hoạt ngay và ghi nhận phần dư vào gateway_payload_json
        $surplusAmount = max(0, round($receivedAmount - $expectedAmount, 2));
        $existingHistory = is_array($order->gateway_payload_json) ? $order->gateway_payload_json : [];

        $order->update([
            'payment_status' => UserSubscription::STATUS_PAID,
            'received_amount' => $receivedAmount,
            'transaction_code' => $transactionCode,
            'start_date' => $newStartDate,
            'end_date' => $newEndDate,
            'gateway_payload_json' => array_merge($existingHistory, [
                'last_transaction' => $sanitizedPayload,
                'surplus_amount' => $surplusAmount,
                'is_renewal' => $isRenewal,
                'reconciled_at' => $now->toIso8601String(),
            ]),
        ]);

        $transactionType = $isRenewal ? 'PLAN_RENEWAL' : 'PLAN_UPGRADE';

        // Khi nâng cấp sang gói mới (khác plan_id), đóng hiệu lực các đơn gói cũ còn hạn để tránh cộng dồn sai về sau
        if (! $isRenewal) {
            $this->supersedePriorActiveSubscriptions($user->id, $order->id, $plan->id, $now);
        }

        $wallet = $this->creditWalletService->applySubscriptionPlanInTransaction(
            user: $user,
            plan: $plan,
            transactionType: $transactionType,
            uniqueKey: "subscription_order_{$order->id}",
            cycleStart: $newStartDate,
            cycleEnd: $newEndDate,
        );

        $creditsAdded = max(0, (int) $plan->included_video_credits);

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'subscription_activated',
            'title' => $isRenewal
                ? "Gia hạn gói {$plan->name} thành công"
                : "Kích hoạt gói {$plan->name} thành công",
            'message' => sprintf(
                'Đơn hàng %s đã được thanh toán (%s đ). Tài khoản đã được cộng +%s Điểm sáng tạo (hạn dùng đến %s).',
                $order->order_code,
                number_format((int) round($receivedAmount), 0, ',', '.'),
                number_format($creditsAdded, 0, ',', '.'),
                $newEndDate->format('d/m/Y')
            ),
            'data_json' => [
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'plan_code' => $plan->code,
                'credits_added' => $creditsAdded,
                'total_plan_credits' => (int) $wallet->plan_credits,
                'surplus_amount' => $surplusAmount,
                'end_date' => $newEndDate->toIso8601String(),
            ],
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => $isRenewal ? 'subscription.renewed' : 'subscription.activated',
            'entity_name' => 'user_subscriptions',
            'entity_id' => (string) $order->id,
            'ip_address' => $ipAddress,
            'meta_json' => [
                'order_code' => $order->order_code,
                'plan_code' => $plan->code,
                'amount_paid' => $expectedAmount,
                'received_amount' => $receivedAmount,
                'surplus_amount' => $surplusAmount,
                'credits_added' => $creditsAdded,
                'transaction_code' => $transactionCode,
                'start_date' => $newStartDate->toIso8601String(),
                'end_date' => $newEndDate->toIso8601String(),
            ],
        ]);

        DB::afterCommit(static function () use ($user, $plan, $order, $expectedAmount, $receivedAmount, $creditsAdded, $wallet, $newStartDate, $newEndDate, $isRenewal): void {
            try {
                Mail::to($user->email)->queue(new SubscriptionActivatedMail(
                    recipientName: $user->full_name ?: $user->email,
                    planName: $plan->name,
                    orderCode: $order->order_code,
                    amountPaid: (int) round($expectedAmount),
                    receivedAmount: (int) round($receivedAmount),
                    creditsAdded: $creditsAdded,
                    totalPlanCredits: (int) $wallet->plan_credits,
                    startDate: $newStartDate->format('d/m/Y'),
                    endDate: $newEndDate->format('d/m/Y'),
                    isRenewal: $isRenewal,
                ));
            } catch (\Throwable $e) {
                Log::warning('Không gửi được email xác nhận kích hoạt gói dịch vụ.', [
                    'order_code' => $order->order_code,
                    'error' => $e->getMessage(),
                ]);
            }
        });

        return ['status' => UserSubscription::STATUS_PAID, 'order_code' => $order->order_code];
    }

    /**
     * @return array{bank_id: string, bank_name: string, account_no: string, account_name: string, template: string}
     */
    private function ensureVietQrConfigured(): array
    {
        $bankId = strtoupper(trim((string) config('services.vietqr.bank_id', 'MB')));
        $bankName = trim((string) config('services.vietqr.bank_name', ''));
        $accountNo = preg_replace('/\s+/', '', trim((string) config('services.vietqr.account_no', ''))) ?? '';
        $accountName = trim((string) config('services.vietqr.account_name', ''));
        $template = trim((string) config('services.vietqr.template', 'compact2')) ?: 'compact2';

        if ($bankId === '' || $accountNo === '') {
            throw new SubscriptionOrderException(
                'payment_gateway_not_configured',
                __('Hệ thống thanh toán VietQR chưa được cấu hình đầy đủ. Vui lòng thử lại sau.'),
                503
            );
        }

        return [
            'bank_id' => $bankId,
            'bank_name' => $bankName !== '' ? $bankName : $bankId,
            'account_no' => $accountNo,
            'account_name' => $accountName,
            'template' => $template,
        ];
    }

    private function ensureNoActiveHigherTierPlan(User $user, Plan $targetPlan): void
    {
        $activeHigherSub = $this->findActiveHigherTierSubscription($user, $targetPlan);
        if ($activeHigherSub === null) {
            return;
        }

        $currentPlanName = $activeHigherSub->plan?->name ?? 'hiện tại';
        $endDateText = $activeHigherSub->end_date?->format('d/m/Y') ?? '';

        throw new SubscriptionOrderException(
            'plan_downgrade_blocked',
            __(
                'Tài khoản đang sử dụng gói :current (hạn đến :date). Không thể chuyển xuống gói thấp hơn khi gói hiện tại còn hiệu lực.',
                ['current' => $currentPlanName, 'date' => $endDateText]
            ),
            422
        );
    }

    private function findActiveHigherTierSubscription(User $user, Plan $targetPlan): ?UserSubscription
    {
        $activeSubs = UserSubscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->whereNotNull('end_date')
            ->where('end_date', '>', now())
            ->orderByDesc('end_date')
            ->lockForUpdate()
            ->get();

        $targetPrice = (float) $targetPlan->price_vnd;

        foreach ($activeSubs as $sub) {
            if ($sub->plan !== null && (float) $sub->plan->price_vnd > $targetPrice) {
                return $sub;
            }
        }

        return null;
    }

    private function supersedePriorActiveSubscriptions(
        int $userId,
        int $newOrderId,
        int $newPlanId,
        CarbonImmutable $now
    ): void {
        $oldActiveSubs = UserSubscription::query()
            ->where('user_id', $userId)
            ->where('id', '!=', $newOrderId)
            ->where('plan_id', '!=', $newPlanId)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->whereNotNull('end_date')
            ->where('end_date', '>', $now)
            ->lockForUpdate()
            ->get();

        foreach ($oldActiveSubs as $oldSub) {
            $history = is_array($oldSub->gateway_payload_json) ? $oldSub->gateway_payload_json : [];
            $oldSub->update([
                'end_date' => $now,
                'gateway_payload_json' => array_merge($history, [
                    'superseded_by_order_id' => $newOrderId,
                    'superseded_at' => $now->toIso8601String(),
                ]),
            ]);
        }
    }

    private function normalizedOrderPrefix(): string
    {
        $raw = strtoupper(trim((string) config('services.vietqr.order_prefix', 'STS')));
        $clean = preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';

        return $clean !== '' ? $clean : 'STS';
    }

    private function verifyWebhookAuthenticity(Request $request): void
    {
        $allowedIpsRaw = trim((string) config('services.vietqr.webhook_allowed_ips', ''));
        if ($allowedIpsRaw !== '') {
            $allowedIps = array_values(array_filter(array_map('trim', explode(',', $allowedIpsRaw))));
            if ($allowedIps !== [] && ! in_array((string) $request->ip(), $allowedIps, true)) {
                Log::warning('VietQR webhook rejected: IP not in allowlist.', ['ip' => $request->ip()]);

                throw new SubscriptionOrderException('webhook_forbidden', __('Forbidden.'), 403);
            }
        }

        $configuredApiKey = trim((string) config('services.vietqr.webhook_api_key', ''));
        $configuredHmacSecret = trim((string) config('services.vietqr.webhook_hmac_secret', ''));

        if ($configuredApiKey === '' && $configuredHmacSecret === '') {
            Log::error('VietQR webhook rejected: neither webhook_api_key nor webhook_hmac_secret is configured.');

            throw new SubscriptionOrderException('webhook_not_configured', __('Webhook chưa được cấu hình bảo mật.'), 503);
        }

        if (app()->isProduction() && $configuredHmacSecret === '') {
            Log::warning('VietQR webhook security warning: running in production without webhook_hmac_secret.');
        }

        if ($allowedIpsRaw !== '' && config('trustedproxy.proxies') === '*') {
            Log::warning('VietQR webhook security warning: IP allowlist is active while TRUSTED_PROXIES is wildcard (*).');
        }

        if ($configuredApiKey !== '') {
            $providedKey = $this->extractWebhookApiKey($request);
            if ($providedKey === '' || ! hash_equals($configuredApiKey, $providedKey)) {
                Log::warning('VietQR webhook rejected: invalid API key.', ['ip' => $request->ip()]);

                throw new SubscriptionOrderException('webhook_unauthorized', __('Unauthorized.'), 401);
            }
        }

        if ($configuredHmacSecret !== '') {
            $providedSignature = $this->extractWebhookSignature($request);
            $expectedSignature = hash_hmac('sha256', (string) $request->getContent(), $configuredHmacSecret);

            if ($providedSignature === '' || ! hash_equals($expectedSignature, strtolower($providedSignature))) {
                Log::warning('VietQR webhook rejected: invalid HMAC signature.', ['ip' => $request->ip()]);

                throw new SubscriptionOrderException('webhook_invalid_signature', __('Invalid signature.'), 401);
            }
        }
    }

    private function extractWebhookApiKey(Request $request): string
    {
        $authHeader = trim((string) $request->header('Authorization', ''));
        if ($authHeader !== '') {
            if (preg_match('/^(?:Apikey|Bearer)\s+(.+)$/i', $authHeader, $matches) === 1) {
                return trim($matches[1]);
            }
        }

        foreach (['X-Api-Key', 'Secure-Token'] as $header) {
            $value = trim((string) $request->header($header, ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function extractWebhookSignature(Request $request): string
    {
        foreach (['X-Webhook-Signature', 'X-Signature'] as $header) {
            $value = trim((string) $request->header($header, ''));
            if ($value !== '') {
                return preg_replace('/^sha256=/i', '', $value) ?? '';
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, mixed>
     */
    private function extractTransactionsFromPayload(array $payload): array
    {
        if (isset($payload['data']) && is_array($payload['data']) && array_is_list($payload['data'])) {
            return $payload['data'];
        }

        if (isset($payload['data']) && is_array($payload['data'])) {
            return [$payload['data']];
        }

        return $payload === [] ? [] : [$payload];
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function isIncomingTransaction(array $tx): bool
    {
        if (isset($tx['transferType'])) {
            return strtolower(trim((string) $tx['transferType'])) === 'in';
        }

        if (isset($tx['amount']) && is_numeric($tx['amount'])) {
            return (float) $tx['amount'] > 0;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function extractTransferAmount(array $tx): float
    {
        foreach (['transferAmount', 'amount'] as $field) {
            if (isset($tx[$field]) && is_numeric($tx[$field])) {
                return (float) $tx[$field];
            }
        }

        return 0.0;
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function validateReceivingAccount(array $tx): ?string
    {
        $configured = preg_replace('/[^A-Za-z0-9]/', '', (string) config('services.vietqr.account_no', '')) ?? '';
        if ($configured === '') {
            return null;
        }

        $candidates = [];
        foreach (['accountNumber', 'subAccount', 'bankAccount'] as $field) {
            if (! empty($tx[$field])) {
                $normalized = preg_replace('/[^A-Za-z0-9]/', '', (string) $tx[$field]) ?? '';
                if ($normalized !== '') {
                    $candidates[] = $normalized;
                }
            }
        }

        if ($candidates === []) {
            return 'ignored_missing_account';
        }

        return in_array($configured, $candidates, true) ? null : 'ignored_account_mismatch';
    }

    private function isDuplicateTransactionCode(string $transactionCode): bool
    {
        return SubscriptionTransaction::where('transaction_code', $transactionCode)->exists()
            || UserSubscription::where('transaction_code', $transactionCode)->exists();
    }

    /**
     * @param  array<string, mixed>  $tx
     * @param  array<string, mixed>  $sanitizedPayload
     */
    private function recordWebhookLog(
        array $tx,
        array $sanitizedPayload,
        ?string $ipAddress,
        ?string $transactionCode,
        ?string $orderCode,
        ?int $userSubscriptionId,
        float $amount,
        string $status
    ): void {
        try {
            $receivingAccount = null;
            foreach (['accountNumber', 'subAccount', 'bankAccount'] as $field) {
                if (! empty($tx[$field])) {
                    $receivingAccount = substr(trim((string) $tx[$field]), 0, 64);
                    break;
                }
            }

            PaymentWebhookLog::create([
                'provider' => self::PAYMENT_METHOD_VIETQR,
                'transaction_code' => $transactionCode,
                'order_code' => $orderCode,
                'user_subscription_id' => $userSubscriptionId,
                'transfer_type' => isset($tx['transferType']) ? substr(strtolower(trim((string) $tx['transferType'])), 0, 16) : null,
                'receiving_account' => $receivingAccount,
                'amount' => max(0, round($amount, 2)),
                'status' => $status,
                'ip_address' => $ipAddress,
                'payload_json' => $sanitizedPayload,
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Không thể ghi bản ghi payment_webhook_logs.', [
                'status' => $status,
                'order_code' => $orderCode,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function extractOrderCode(array $tx): ?string
    {
        $prefix = $this->normalizedOrderPrefix();
        $pattern = '/(?<![A-Z0-9])('.preg_quote($prefix, '/').'[0-9]{1,20})(?![A-Z0-9])/i';

        foreach (['code', 'content', 'description'] as $field) {
            $raw = $tx[$field] ?? null;
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }

            if (preg_match($pattern, $raw, $matches) === 1) {
                return strtoupper($matches[1]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function extractTopupOrderCode(array $tx): ?string
    {
        $pattern = '/(?<![A-Z0-9])('.preg_quote(CreditPurchaseService::ORDER_PREFIX, '/').'[0-9]{1,20})(?![A-Z0-9])/i';

        foreach (['code', 'content', 'description'] as $field) {
            $raw = $tx[$field] ?? null;
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }

            if (preg_match($pattern, $raw, $matches) === 1) {
                return strtoupper($matches[1]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tx
     */
    private function buildGatewayTransactionCode(array $tx): string
    {
        $gatewayId = $tx['id'] ?? null;
        if (is_int($gatewayId) || (is_string($gatewayId) && trim($gatewayId) !== '')) {
            return 'gateway_tx_'.substr(trim((string) $gatewayId), 0, 80);
        }

        $referenceCode = $tx['referenceCode'] ?? $tx['tid'] ?? null;
        if (is_string($referenceCode) && trim($referenceCode) !== '') {
            return 'gateway_ref_'.substr(trim($referenceCode), 0, 80);
        }

        $fingerprint = hash('sha256', json_encode([
            $tx['gateway'] ?? null,
            $tx['transactionDate'] ?? $tx['when'] ?? null,
            $tx['accountNumber'] ?? null,
            $tx['transferAmount'] ?? $tx['amount'] ?? null,
            $tx['content'] ?? $tx['description'] ?? null,
        ], JSON_THROW_ON_ERROR));

        return 'gateway_hash_'.substr($fingerprint, 0, 64);
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array<string, mixed>
     */
    private function sanitizeWebhookPayload(array $tx): array
    {
        $allowed = [
            'id',
            'gateway',
            'transactionDate',
            'when',
            'accountNumber',
            'subAccount',
            'code',
            'content',
            'transferType',
            'description',
            'transferAmount',
            'amount',
            'referenceCode',
            'tid',
        ];

        $sanitized = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $tx)) {
                $sanitized[$key] = $tx[$key];
            }
        }

        return $sanitized;
    }
}

<?php

namespace App\Services\Billing;

use App\Models\ActivityLog;
use App\Models\CreditPackage;
use App\Models\CreditPurchase;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreditPurchaseService
{
    public const PAYMENT_METHOD_VIETQR = 'vietqr';

    public const ORDER_PREFIX = 'TOP';

    private const REUSE_MIN_TTL_MINUTES = 5;

    public function __construct(
        private readonly CreditWalletService $creditWalletService,
    ) {}

    /**
     * @return Collection<int, CreditPackage>
     */
    public function listActivePackages(): Collection
    {
        return CreditPackage::query()
            ->where('is_active', true)
            ->orderBy('price_vnd')
            ->orderBy('id')
            ->get();
    }

    /**
     * Tạo đơn mua lẻ Credit mới hoặc trả về đơn `pending` còn hạn > 5 phút.
     *
     * @return array{order: CreditPurchase, reused: bool}
     */
    public function createOrReuseOrder(User $user, string $packageCode, ?string $ipAddress = null): array
    {
        if ($user->trashed() || ! $user->isActive()) {
            throw new SubscriptionOrderException(
                'account_inactive',
                __('Tài khoản của bạn hiện không ở trạng thái hoạt động nên không thể tạo đơn nạp Credit.'),
                403
            );
        }

        if ($user->email_verified_at === null) {
            throw new SubscriptionOrderException(
                'email_unverified',
                __('Vui lòng xác minh email trước khi nạp Credit.'),
                403
            );
        }

        /** @var CreditPackage|null $package */
        $package = CreditPackage::query()
            ->whereRaw('LOWER(code) = ?', [strtolower(trim($packageCode))])
            ->first();

        if ($package === null || ! $package->is_active) {
            throw new SubscriptionOrderException(
                'credit_package_unavailable',
                __('Gói nạp Credit không tồn tại hoặc hiện đã ngừng bán.'),
                422
            );
        }

        if ((float) $package->price_vnd <= 0 || (int) $package->credit_amount <= 0) {
            throw new SubscriptionOrderException(
                'invalid_credit_package',
                __('Gói nạp Credit có giá trị không hợp lệ.'),
                422
            );
        }

        $this->ensureVietQrConfigured();
        $ttlMinutes = max(5, (int) config('services.vietqr.order_ttl_minutes', 15));

        return Cache::lock("credit_purchase_order:user:{$user->id}", 10)->block(5, function () use ($user, $package, $ttlMinutes, $ipAddress): array {
            return DB::transaction(function () use ($user, $package, $ttlMinutes, $ipAddress): array {
                $reuseThreshold = now()->addMinutes(self::REUSE_MIN_TTL_MINUTES);

                /** @var CreditPurchase|null $existing */
                $existing = CreditPurchase::query()
                    ->where('user_id', $user->id)
                    ->where('credit_package_id', $package->id)
                    ->where('payment_method', self::PAYMENT_METHOD_VIETQR)
                    ->where('payment_status', CreditPurchase::STATUS_PENDING)
                    ->where('expires_at', '>', $reuseThreshold)
                    ->where('amount_paid', $package->price_vnd)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->setRelation('creditPackage', $package);

                    return ['order' => $existing, 'reused' => true];
                }

                $tempOrderCode = 'TMPT'.strtoupper(Str::random(18));

                /** @var CreditPurchase $purchase */
                $purchase = CreditPurchase::create([
                    'order_code' => $tempOrderCode,
                    'user_id' => $user->id,
                    'credit_package_id' => $package->id,
                    'amount_paid' => $package->price_vnd,
                    'received_amount' => 0,
                    'payment_method' => self::PAYMENT_METHOD_VIETQR,
                    'payment_status' => CreditPurchase::STATUS_PENDING,
                    'expires_at' => now()->addMinutes($ttlMinutes),
                ]);

                $orderCode = self::ORDER_PREFIX.$purchase->id;
                $purchase->update(['order_code' => $orderCode]);
                $purchase->setRelation('creditPackage', $package);

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'credit_purchase.order_created',
                    'entity_name' => 'credit_purchases',
                    'entity_id' => (string) $purchase->id,
                    'ip_address' => $ipAddress,
                    'meta_json' => [
                        'order_code' => $orderCode,
                        'package_code' => $package->code,
                        'credit_amount' => (int) $package->credit_amount,
                        'amount_paid' => (float) $purchase->amount_paid,
                    ],
                ]);

                return [
                    'order' => $purchase->fresh(['creditPackage']),
                    'reused' => false,
                ];
            });
        });
    }

    public function getOrderForUser(User $user, int $orderId): CreditPurchase
    {
        $purchase = CreditPurchase::query()
            ->with('creditPackage')
            ->where('id', $orderId)
            ->where('user_id', $user->id)
            ->first();

        if ($purchase === null) {
            throw new SubscriptionOrderException(
                'credit_purchase_not_found',
                __('Không tìm thấy đơn nạp Credit.'),
                404
            );
        }

        return $purchase;
    }

    /**
     * @return Collection<int, CreditPurchase>
     */
    public function listOrdersForUser(User $user, int $limit = 20): Collection
    {
        return CreditPurchase::query()
            ->with('creditPackage')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 50)))
            ->get();
    }

    public function cancelOrderForUser(User $user, int $orderId, ?string $ipAddress = null): CreditPurchase
    {
        return DB::transaction(function () use ($user, $orderId, $ipAddress): CreditPurchase {
            /** @var CreditPurchase|null $purchase */
            $purchase = CreditPurchase::query()
                ->with('creditPackage')
                ->where('id', $orderId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($purchase === null) {
                throw new SubscriptionOrderException(
                    'credit_purchase_not_found',
                    __('Không tìm thấy đơn nạp Credit.'),
                    404
                );
            }

            if ($purchase->payment_status !== CreditPurchase::STATUS_PENDING) {
                throw new SubscriptionOrderException(
                    'credit_purchase_cannot_cancel',
                    __('Chỉ có thể hủy đơn nạp Credit đang ở trạng thái chờ thanh toán.'),
                    422
                );
            }

            $purchase->update(['payment_status' => CreditPurchase::STATUS_CANCELLED]);

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'credit_purchase.order_cancelled',
                'entity_name' => 'credit_purchases',
                'entity_id' => (string) $purchase->id,
                'ip_address' => $ipAddress,
                'meta_json' => ['order_code' => $purchase->order_code],
            ]);

            return $purchase->fresh(['creditPackage']);
        });
    }

    /**
     * @return array{image_url: string, bank_id: string, bank_name: string, account_no: string, account_name: string, transfer_content: string, amount: int}
     */
    public function buildQrData(CreditPurchase $purchase): array
    {
        $config = $this->ensureVietQrConfigured();
        $amount = max(0, (int) round((float) $purchase->amount_paid));

        $baseUrl = sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png',
            rawurlencode($config['bank_id']),
            rawurlencode($config['account_no']),
            rawurlencode($config['template'])
        );

        $query = http_build_query(
            array_filter([
                'amount' => $amount,
                'addInfo' => $purchase->order_code,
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
            'transfer_content' => (string) $purchase->order_code,
            'amount' => $amount,
        ];
    }

    /**
     * Xử lý giao dịch Webhook VietQR cho mã nạp lẻ `TOP{id}`.
     *
     * @param  array<string, mixed>  $sanitizedPayload
     * @return array{status: string, order_code?: string}
     */
    public function processWebhookTransaction(
        array $sanitizedPayload,
        string $transactionCode,
        string $orderCode,
        float $transferAmount,
        ?string $ipAddress
    ): array {
        if (CreditPurchase::where('transaction_code', $transactionCode)->exists()) {
            return ['status' => 'duplicate_ignored', 'order_code' => $orderCode];
        }

        /** @var CreditPurchase|null $preview */
        $preview = CreditPurchase::query()
            ->select(['id', 'user_id', 'order_code'])
            ->where('order_code', $orderCode)
            ->first();

        if ($preview === null) {
            return ['status' => 'ignored_order_not_found', 'order_code' => $orderCode];
        }

        return Cache::lock("vietqr_topup_tx:{$transactionCode}", 10)->block(5, function () use (
            $preview,
            $transactionCode,
            $transferAmount,
            $sanitizedPayload,
            $ipAddress
        ): array {
            return $this->creditWalletService->withUserWalletLock($preview->user_id, function () use (
                $preview,
                $transactionCode,
                $transferAmount,
                $sanitizedPayload,
                $ipAddress
            ): array {
                if (CreditPurchase::where('transaction_code', $transactionCode)->exists()) {
                    return ['status' => 'duplicate_ignored', 'order_code' => $preview->order_code];
                }

                /** @var CreditPurchase $purchase */
                $purchase = CreditPurchase::query()
                    ->where('id', $preview->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($purchase->payment_status === CreditPurchase::STATUS_PAID) {
                    return ['status' => 'already_paid', 'order_code' => $purchase->order_code];
                }

                if ($purchase->payment_status === CreditPurchase::STATUS_MANUAL_REVIEW) {
                    return ['status' => 'already_manual_review', 'order_code' => $purchase->order_code];
                }

                /** @var User $user */
                $user = User::query()->lockForUpdate()->findOrFail($purchase->user_id);
                /** @var CreditPackage|null $package */
                $package = CreditPackage::find($purchase->credit_package_id);

                $expectedAmount = round((float) $purchase->amount_paid, 2);
                $incomingAmount = round($transferAmount, 2);
                $totalReceived = round((float) $purchase->received_amount + $incomingAmount, 2);
                $existingHistory = is_array($purchase->gateway_payload_json) ? $purchase->gateway_payload_json : [];

                if ($purchase->payment_status === CreditPurchase::STATUS_CANCELLED || $package === null || ! $package->is_active) {
                    $purchase->update([
                        'payment_status' => CreditPurchase::STATUS_MANUAL_REVIEW,
                        'received_amount' => $totalReceived,
                        'transaction_code' => $transactionCode,
                        'gateway_payload_json' => array_merge($existingHistory, [
                            'last_transaction' => $sanitizedPayload,
                            'reason' => $purchase->payment_status === CreditPurchase::STATUS_CANCELLED
                                ? 'order_cancelled_before_payment'
                                : 'package_inactive_or_missing',
                            'reconciled_at' => now()->toIso8601String(),
                        ]),
                    ]);

                    ActivityLog::create([
                        'user_id' => $user->id,
                        'action' => 'credit_purchase.manual_review',
                        'entity_name' => 'credit_purchases',
                        'entity_id' => (string) $purchase->id,
                        'ip_address' => $ipAddress,
                        'meta_json' => [
                            'order_code' => $purchase->order_code,
                            'received_amount' => $totalReceived,
                            'transaction_code' => $transactionCode,
                        ],
                    ]);

                    return ['status' => CreditPurchase::STATUS_MANUAL_REVIEW, 'order_code' => $purchase->order_code];
                }

                if ($totalReceived < $expectedAmount) {
                    $purchase->update([
                        'payment_status' => CreditPurchase::STATUS_UNDERPAID,
                        'received_amount' => $totalReceived,
                        'transaction_code' => $transactionCode,
                        'gateway_payload_json' => array_merge($existingHistory, [
                            'last_transaction' => $sanitizedPayload,
                            'shortfall_amount' => max(0, round($expectedAmount - $totalReceived, 2)),
                            'reconciled_at' => now()->toIso8601String(),
                        ]),
                    ]);

                    UserNotification::create([
                        'user_id' => $user->id,
                        'type' => 'credit_purchase_underpaid',
                        'title' => "Đơn nạp {$purchase->order_code} chuyển khoản thiếu tiền",
                        'message' => sprintf(
                            'Đã nhận %s đ cho đơn %s (%s), còn thiếu %s đ.',
                            number_format((int) round($totalReceived), 0, ',', '.'),
                            $purchase->order_code,
                            $package->name,
                            number_format((int) round($expectedAmount - $totalReceived), 0, ',', '.')
                        ),
                    ]);

                    return ['status' => CreditPurchase::STATUS_UNDERPAID, 'order_code' => $purchase->order_code];
                }

                $purchase->update([
                    'payment_status' => CreditPurchase::STATUS_PAID,
                    'received_amount' => $totalReceived,
                    'transaction_code' => $transactionCode,
                    'paid_at' => now(),
                    'gateway_payload_json' => array_merge($existingHistory, [
                        'last_transaction' => $sanitizedPayload,
                        'surplus_amount' => max(0, round($totalReceived - $expectedAmount, 2)),
                        'reconciled_at' => now()->toIso8601String(),
                    ]),
                ]);

                $wallet = $this->creditWalletService->addPurchasedCreditsInTransaction(
                    $user,
                    (int) $package->credit_amount,
                    $purchase->id,
                    "credit_purchase_{$purchase->id}"
                );

                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => 'credit_purchase_paid',
                    'title' => "Nạp thành công {$package->credit_amount} Credit",
                    'message' => sprintf(
                        'Đơn nạp %s đã thanh toán thành công. Tài khoản được cộng +%s Credit vào số dư tích lũy.',
                        $purchase->order_code,
                        number_format((int) $package->credit_amount, 0, ',', '.')
                    ),
                    'data_json' => [
                        'purchase_id' => $purchase->id,
                        'order_code' => $purchase->order_code,
                        'credit_amount' => (int) $package->credit_amount,
                        'usable_credits_after' => (int) $wallet->usable_credits,
                    ],
                ]);

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'credit_purchase.paid',
                    'entity_name' => 'credit_purchases',
                    'entity_id' => (string) $purchase->id,
                    'ip_address' => $ipAddress,
                    'meta_json' => [
                        'order_code' => $purchase->order_code,
                        'package_code' => $package->code,
                        'credit_amount' => (int) $package->credit_amount,
                        'received_amount' => $totalReceived,
                        'transaction_code' => $transactionCode,
                    ],
                ]);

                return ['status' => CreditPurchase::STATUS_PAID, 'order_code' => $purchase->order_code];
            });
        });
    }

    public function expireStalePendingOrders(): int
    {
        return CreditPurchase::query()
            ->where('payment_status', CreditPurchase::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update([
                'payment_status' => CreditPurchase::STATUS_EXPIRED,
                'updated_at' => now(),
            ]);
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
}

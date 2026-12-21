<?php

namespace App\Services\Admin;

use App\Mail\SubscriptionActivatedMail;
use App\Models\ActivityLog;
use App\Models\PaymentWebhookLog;
use App\Models\Plan;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSubscription;
use App\Services\Billing\CreditWalletService;
use App\Services\Billing\SubscriptionOrderException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminSubscriptionService
{
    public function __construct(
        private readonly CreditWalletService $creditWalletService,
    ) {}

    /**
     * @return array{
     *   total_orders: int,
     *   paid_orders: int,
     *   pending_orders: int,
     *   attention_orders: int,
     *   total_revenue_vnd: float,
     *   unmatched_webhook_logs: int
     * }
     */
    public function getStats(): array
    {
        $totalOrders = UserSubscription::count();
        $paidOrders = UserSubscription::where('payment_status', UserSubscription::STATUS_PAID)->count();
        $pendingOrders = UserSubscription::where('payment_status', UserSubscription::STATUS_PENDING)->count();
        $attentionOrders = UserSubscription::whereIn('payment_status', [
            UserSubscription::STATUS_UNDERPAID,
            UserSubscription::STATUS_MANUAL_REVIEW,
        ])->count();
        $totalRevenueVnd = (float) UserSubscription::where('payment_status', UserSubscription::STATUS_PAID)
            ->sum('received_amount');

        $unmatchedWebhookLogs = PaymentWebhookLog::whereIn('status', [
            'ignored_no_order_code',
            'ignored_order_not_found',
            'ignored_missing_account',
            'ignored_account_mismatch',
            'underpaid',
            'manual_review',
        ])->count();

        return [
            'total_orders' => $totalOrders,
            'paid_orders' => $paidOrders,
            'pending_orders' => $pendingOrders,
            'attention_orders' => $attentionOrders,
            'total_revenue_vnd' => $totalRevenueVnd,
            'unmatched_webhook_logs' => $unmatchedWebhookLogs,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listOrders(array $filters): LengthAwarePaginator
    {
        $perPage = max(5, min(50, (int) ($filters['per_page'] ?? 15)));
        $query = UserSubscription::query()
            ->with(['user:id,full_name,email', 'plan', 'transactions'])
            ->orderByDesc('id');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->where('order_code', 'like', $like)
                    ->orWhere('transaction_code', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like): void {
                        $userQuery->where('email', 'like', $like)
                            ->orWhere('full_name', 'like', $like);
                    });
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $query->where('payment_status', $status);
        }

        $planCode = trim((string) ($filters['plan_code'] ?? ''));
        if ($planCode !== '') {
            $query->whereHas('plan', fn ($planQuery) => $planQuery->whereRaw('LOWER(code) = ?', [strtolower($planCode)]));
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listWebhookLogs(array $filters): LengthAwarePaginator
    {
        $perPage = max(5, min(50, (int) ($filters['per_page'] ?? 20)));
        $query = PaymentWebhookLog::query()->orderByDesc('id');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->where('order_code', 'like', $like)
                    ->orWhere('transaction_code', 'like', $like)
                    ->orWhere('receiving_account', 'like', $like);
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    /**
     * Kích hoạt thủ công / đối soát bù cho đơn chưa `paid` và chưa `refunded`.
     */
    public function manualActivateOrder(
        User $admin,
        int $orderId,
        string $bankTransactionCode,
        string $reason,
        ?float $receivedAmount = null,
        ?string $ipAddress = null
    ): UserSubscription {
        $txCode = trim($bankTransactionCode);
        $cleanReason = trim($reason);

        /** @var UserSubscription $orderPreview */
        $orderPreview = UserSubscription::query()
            ->select(['id', 'user_id'])
            ->find($orderId);

        if ($orderPreview === null) {
            throw new SubscriptionOrderException(
                'subscription_order_not_found',
                __('Không tìm thấy đơn hàng thanh toán.'),
                404
            );
        }

        return $this->creditWalletService->withUserWalletLock($orderPreview->user_id, function () use (
            $admin,
            $orderId,
            $txCode,
            $cleanReason,
            $receivedAmount,
            $ipAddress
        ): UserSubscription {
            /** @var UserSubscription|null $order */
            $order = UserSubscription::query()
                ->with('plan')
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new SubscriptionOrderException(
                    'subscription_order_not_found',
                    __('Không tìm thấy đơn hàng thanh toán.'),
                    404
                );
            }

            if (in_array($order->payment_status, [UserSubscription::STATUS_PAID, UserSubscription::STATUS_REFUNDED], true)) {
                throw new SubscriptionOrderException(
                    'subscription_already_settled',
                    __('Đơn hàng đã ở trạng thái hoàn tất hoặc đã hoàn tiền nên không thể kích hoạt lại.'),
                    422
                );
            }

            $duplicateOnOtherOrder = UserSubscription::query()
                ->where('transaction_code', $txCode)
                ->where('id', '!=', $order->id)
                ->exists()
                || SubscriptionTransaction::query()
                    ->where('transaction_code', $txCode)
                    ->where('user_subscription_id', '!=', $order->id)
                    ->exists();

            if ($duplicateOnOtherOrder) {
                throw new SubscriptionOrderException(
                    'duplicate_transaction_code',
                    __('Mã giao dịch ngân hàng này đã được gắn cho một đơn hàng khác.'),
                    422
                );
            }

            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($order->user_id);
            /** @var Plan|null $plan */
            $plan = $order->plan;

            if ($plan === null) {
                throw new SubscriptionOrderException(
                    'plan_unavailable',
                    __('Không tìm thấy thông tin gói dịch vụ của đơn hàng.'),
                    422
                );
            }

            $expectedAmount = round((float) $order->amount_paid, 2);
            $finalReceivedAmount = $receivedAmount !== null
                ? round($receivedAmount, 2)
                : max(round((float) $order->received_amount, 2), $expectedAmount);

            $now = CarbonImmutable::now();
            $durationDays = max(1, (int) ($plan->duration_days ?: 30));

            $activeHigherSub = UserSubscription::query()
                ->with('plan')
                ->where('user_id', $user->id)
                ->where('id', '!=', $order->id)
                ->where('payment_status', UserSubscription::STATUS_PAID)
                ->whereNotNull('end_date')
                ->where('end_date', '>', $now)
                ->orderByDesc('end_date')
                ->lockForUpdate()
                ->get()
                ->first(fn (UserSubscription $sub) => $sub->plan !== null && (float) $sub->plan->price_vnd > (float) $plan->price_vnd);

            if ($activeHigherSub !== null) {
                throw new SubscriptionOrderException(
                    'plan_downgrade_blocked',
                    __('Tài khoản đang có gói cao hơn (:current, hạn đến :date). Không thể kích hoạt đơn gói thấp hơn gây ghi đè hạ cấp.', [
                        'current' => $activeHigherSub->plan?->name ?? 'cao hơn',
                        'date' => $activeHigherSub->end_date?->format('d/m/Y') ?? '',
                    ]),
                    422
                );
            }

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

            if (! SubscriptionTransaction::where('transaction_code', $txCode)->exists()) {
                $existingChildSum = (float) SubscriptionTransaction::where('user_subscription_id', $order->id)->sum('amount');
                $deltaAmount = max(0, round($finalReceivedAmount - $existingChildSum, 2));
                if ($deltaAmount > 0) {
                    SubscriptionTransaction::create([
                        'user_subscription_id' => $order->id,
                        'transaction_code' => $txCode,
                        'amount' => $deltaAmount,
                        'gateway_payload_json' => [
                            'manual_reconciliation' => true,
                            'admin_id' => $admin->id,
                            'reason' => $cleanReason,
                        ],
                        'ip_address' => $ipAddress,
                        'received_at' => $now,
                    ]);
                }
            }

            if (! $isRenewal) {
                $oldActiveSubs = UserSubscription::query()
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $order->id)
                    ->where('plan_id', '!=', $plan->id)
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
                            'superseded_by_order_id' => $order->id,
                            'superseded_at' => $now->toIso8601String(),
                        ]),
                    ]);
                }
            }

            $existingHistory = is_array($order->gateway_payload_json) ? $order->gateway_payload_json : [];
            $surplusAmount = max(0, round($finalReceivedAmount - $expectedAmount, 2));

            $order->update([
                'payment_status' => UserSubscription::STATUS_PAID,
                'received_amount' => $finalReceivedAmount,
                'transaction_code' => $txCode,
                'start_date' => $newStartDate,
                'end_date' => $newEndDate,
                'gateway_payload_json' => array_merge($existingHistory, [
                    'surplus_amount' => $surplusAmount,
                    'is_renewal' => $isRenewal,
                    'manual_reconciliation' => [
                        'admin_id' => $admin->id,
                        'admin_email' => $admin->email,
                        'bank_transaction_code' => $txCode,
                        'reason' => $cleanReason,
                        'reconciled_at' => $now->toIso8601String(),
                    ],
                ]),
            ]);

            $transactionType = $isRenewal ? 'PLAN_RENEWAL' : 'PLAN_UPGRADE';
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
                    'Đơn hàng %s đã được đối soát và kích hoạt (%s đ). Tài khoản được cộng +%s Điểm tạo video (hạn dùng đến %s).',
                    $order->order_code,
                    number_format((int) round($finalReceivedAmount), 0, ',', '.'),
                    number_format($creditsAdded, 0, ',', '.'),
                    $newEndDate->format('d/m/Y')
                ),
                'data_json' => [
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'plan_code' => $plan->code,
                    'credits_added' => $creditsAdded,
                    'manual_reconciled' => true,
                ],
            ]);

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => 'admin.subscription.manual_activated',
                'entity_name' => 'user_subscriptions',
                'entity_id' => (string) $order->id,
                'ip_address' => $ipAddress,
                'meta_json' => [
                    'admin_id' => $admin->id,
                    'target_user_id' => $user->id,
                    'order_code' => $order->order_code,
                    'plan_code' => $plan->code,
                    'bank_transaction_code' => $txCode,
                    'reason' => $cleanReason,
                    'received_amount' => $finalReceivedAmount,
                    'credits_added' => $creditsAdded,
                    'is_renewal' => $isRenewal,
                ],
            ]);

            DB::afterCommit(static function () use ($user, $plan, $order, $expectedAmount, $finalReceivedAmount, $creditsAdded, $wallet, $newStartDate, $newEndDate, $isRenewal): void {
                try {
                    Mail::to($user->email)->queue(new SubscriptionActivatedMail(
                        recipientName: $user->full_name ?: $user->email,
                        planName: $plan->name,
                        orderCode: $order->order_code,
                        amountPaid: (int) round($expectedAmount),
                        receivedAmount: (int) round($finalReceivedAmount),
                        creditsAdded: $creditsAdded,
                        totalPlanCredits: (int) $wallet->plan_credits,
                        startDate: $newStartDate->format('d/m/Y'),
                        endDate: $newEndDate->format('d/m/Y'),
                        isRenewal: $isRenewal,
                    ));
                } catch (\Throwable $e) {
                    Log::warning('Không gửi được email sau khi admin kích hoạt thủ công đơn hàng.', [
                        'order_code' => $order->order_code,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

            return $order->fresh(['user:id,full_name,email', 'plan', 'transactions']);
        });
    }

    /**
     * Đánh dấu đơn hàng đã hoàn tiền (chỉ áp dụng cho đơn chưa kích hoạt paid và chưa refunded).
     */
    public function markRefunded(
        User $admin,
        int $orderId,
        string $reason,
        ?string $refundReference = null,
        ?string $ipAddress = null
    ): UserSubscription {
        $cleanReason = trim($reason);
        $cleanRef = $refundReference !== null ? trim($refundReference) : null;

        return DB::transaction(function () use ($admin, $orderId, $cleanReason, $cleanRef, $ipAddress): UserSubscription {
            /** @var UserSubscription|null $order */
            $order = UserSubscription::query()
                ->with(['user:id,full_name,email', 'plan', 'transactions'])
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new SubscriptionOrderException(
                    'subscription_order_not_found',
                    __('Không tìm thấy đơn hàng thanh toán.'),
                    404
                );
            }

            if (in_array($order->payment_status, [UserSubscription::STATUS_PAID, UserSubscription::STATUS_REFUNDED], true)) {
                throw new SubscriptionOrderException(
                    'cannot_refund_status',
                    __('Chỉ có thể đánh dấu hoàn tiền cho đơn hàng chưa kích hoạt hoặc đang chờ đối soát.'),
                    422
                );
            }

            $existingHistory = is_array($order->gateway_payload_json) ? $order->gateway_payload_json : [];
            $now = CarbonImmutable::now();

            $order->update([
                'payment_status' => UserSubscription::STATUS_REFUNDED,
                'gateway_payload_json' => array_merge($existingHistory, [
                    'refund' => [
                        'admin_id' => $admin->id,
                        'admin_email' => $admin->email,
                        'reason' => $cleanReason,
                        'refund_reference' => $cleanRef !== '' ? $cleanRef : null,
                        'refunded_at' => $now->toIso8601String(),
                    ],
                ]),
            ]);

            UserNotification::create([
                'user_id' => $order->user_id,
                'type' => 'subscription_refunded',
                'title' => "Đơn {$order->order_code} đã được xử lý hoàn tiền",
                'message' => sprintf(
                    'Đơn hàng %s đã được quản trị viên xác nhận hoàn tiền (%s).',
                    $order->order_code,
                    $cleanReason
                ),
                'data_json' => [
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'reason' => $cleanReason,
                    'refund_reference' => $cleanRef !== '' ? $cleanRef : null,
                ],
            ]);

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => 'admin.subscription.marked_refunded',
                'entity_name' => 'user_subscriptions',
                'entity_id' => (string) $order->id,
                'ip_address' => $ipAddress,
                'meta_json' => [
                    'admin_id' => $admin->id,
                    'target_user_id' => $order->user_id,
                    'order_code' => $order->order_code,
                    'reason' => $cleanReason,
                    'refund_reference' => $cleanRef !== '' ? $cleanRef : null,
                    'received_amount' => (float) $order->received_amount,
                ],
            ]);

            return $order->fresh(['user:id,full_name,email', 'plan', 'transactions']);
        });
    }
}

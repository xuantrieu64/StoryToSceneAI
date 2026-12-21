<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminSubscriptionResource;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Admin\AdminSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Quản trị đơn hàng gói dịch vụ & đối soát thủ công (yêu cầu auth:sanctum + admin). */
class AdminSubscriptionController extends Controller
{
    public function __construct(
        private readonly AdminSubscriptionService $subscriptions,
    ) {}

    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => $this->subscriptions->getStats(),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(UserSubscription::STATUSES)],
            'plan_code' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return AdminSubscriptionResource::collection($this->subscriptions->listOrders($filters));
    }

    public function show(int $subscription): AdminSubscriptionResource
    {
        $order = UserSubscription::query()
            ->with(['user:id,full_name,email', 'plan', 'transactions'])
            ->findOrFail($subscription);

        return new AdminSubscriptionResource($order);
    }

    public function manualActivate(Request $request, int $subscription): JsonResponse
    {
        $data = $request->validate([
            'bank_transaction_code' => ['required', 'string', 'min:3', 'max:100'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'received_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
        ], [
            'bank_transaction_code.required' => __('Vui lòng nhập mã giao dịch ngân hàng đối soát.'),
            'reason.required' => __('Vui lòng nhập lý do kích hoạt thủ công.'),
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $updated = $this->subscriptions->manualActivateOrder(
            admin: $admin,
            orderId: $subscription,
            bankTransactionCode: (string) $data['bank_transaction_code'],
            reason: (string) $data['reason'],
            receivedAmount: array_key_exists('received_amount', $data) && $data['received_amount'] !== null
                ? (float) $data['received_amount']
                : null,
            ipAddress: $request->ip(),
        );

        return response()->json([
            'message' => __('Đã kích hoạt thủ công đơn hàng thành công.'),
            'data' => new AdminSubscriptionResource($updated),
        ]);
    }

    public function refund(Request $request, int $subscription): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'refund_reference' => ['nullable', 'string', 'max:100'],
        ], [
            'reason.required' => __('Vui lòng nhập lý do hoàn tiền.'),
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $updated = $this->subscriptions->markRefunded(
            admin: $admin,
            orderId: $subscription,
            reason: (string) $data['reason'],
            refundReference: isset($data['refund_reference']) ? (string) $data['refund_reference'] : null,
            ipAddress: $request->ip(),
        );

        return response()->json([
            'message' => __('Đã đánh dấu hoàn tiền cho đơn hàng.'),
            'data' => new AdminSubscriptionResource($updated),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\CreateSubscriptionOrderRequest;
use App\Http\Resources\SubscriptionOrderResource;
use App\Models\User;
use App\Services\Billing\SubscriptionOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionOrderService $orders,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $list = $this->orders->listOrdersForUser($user);

        return response()->json([
            'orders' => SubscriptionOrderResource::collection($list),
        ]);
    }

    public function store(CreateSubscriptionOrderRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->orders->createOrReuseOrder(
            $user,
            $request->validated('plan_code'),
            $request->ip(),
        );

        return response()->json([
            'order' => new SubscriptionOrderResource($result['order']),
            'reused' => $result['reused'],
        ], $result['reused'] ? 200 : 201);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $subscription = $this->orders->getOrderForUser($user, $order);

        return response()->json([
            'order' => new SubscriptionOrderResource($subscription),
        ]);
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $subscription = $this->orders->cancelOrderForUser($user, $order, $request->ip());

        return response()->json([
            'order' => new SubscriptionOrderResource($subscription),
        ]);
    }
}

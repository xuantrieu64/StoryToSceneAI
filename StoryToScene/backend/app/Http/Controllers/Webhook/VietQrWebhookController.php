<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Billing\SubscriptionOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VietQrWebhookController extends Controller
{
    public function __construct(
        private readonly SubscriptionOrderService $orders,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $result = $this->orders->handleVietQrWebhook($request);

        return response()->json($result, 200);
    }
}

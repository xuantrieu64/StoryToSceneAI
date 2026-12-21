<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminWebhookLogResource;
use App\Services\Admin\AdminSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Quản trị nhật ký Webhook thanh toán VietQR (yêu cầu auth:sanctum + admin). */
class AdminWebhookLogController extends Controller
{
    public function __construct(
        private readonly AdminSubscriptionService $subscriptions,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:48'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return AdminWebhookLogResource::collection($this->subscriptions->listWebhookLogs($filters));
    }
}

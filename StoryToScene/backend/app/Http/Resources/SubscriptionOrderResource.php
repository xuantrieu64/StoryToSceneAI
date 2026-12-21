<?php

namespace App\Http\Resources;

use App\Models\UserSubscription;
use App\Services\Billing\SubscriptionOrderService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserSubscription */
class SubscriptionOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isExpired = $this->isExpired();
        $effectiveStatus = ($this->payment_status === UserSubscription::STATUS_PENDING && $isExpired)
            ? UserSubscription::STATUS_EXPIRED
            : $this->payment_status;

        $ttlSeconds = $this->expires_at !== null
            ? max(0, (int) now()->diffInSeconds($this->expires_at, false))
            : 0;

        $qr = ($this->payment_method === SubscriptionOrderService::PAYMENT_METHOD_VIETQR
            && $effectiveStatus === UserSubscription::STATUS_PENDING)
            ? app(SubscriptionOrderService::class)->buildQrData($this->resource)
            : null;

        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'plan' => $this->whenLoaded('plan', fn () => [
                'id' => $this->plan->id,
                'code' => $this->plan->code,
                'name' => $this->plan->name,
                'price_vnd' => (float) $this->plan->price_vnd,
                'duration_days' => (int) $this->plan->duration_days,
                'included_video_credits' => (int) $this->plan->included_video_credits,
            ]),
            'amount_paid' => (float) $this->amount_paid,
            'received_amount' => (float) $this->received_amount,
            'payment_method' => $this->payment_method,
            'payment_status' => $effectiveStatus,
            'is_expired' => $isExpired,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'ttl_seconds' => $ttlSeconds,
            'start_date' => $this->start_date?->toIso8601String(),
            'end_date' => $this->end_date?->toIso8601String(),
            'qr' => $qr,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

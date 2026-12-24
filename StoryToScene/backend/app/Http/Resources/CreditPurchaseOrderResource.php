<?php

namespace App\Http\Resources;

use App\Models\CreditPurchase;
use App\Services\Billing\CreditPurchaseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditPurchase */
class CreditPurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isExpired = $this->expires_at !== null && $this->expires_at->isPast();
        $effectiveStatus = ($this->payment_status === CreditPurchase::STATUS_PENDING && $isExpired)
            ? CreditPurchase::STATUS_EXPIRED
            : $this->payment_status;

        $ttlSeconds = $this->expires_at !== null
            ? max(0, (int) now()->diffInSeconds($this->expires_at, false))
            : 0;

        $qr = ($this->payment_method === CreditPurchaseService::PAYMENT_METHOD_VIETQR
            && $effectiveStatus === CreditPurchase::STATUS_PENDING)
            ? app(CreditPurchaseService::class)->buildQrData($this->resource)
            : null;

        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'package' => $this->whenLoaded('creditPackage', fn () => [
                'id' => $this->creditPackage->id,
                'code' => $this->creditPackage->code,
                'name' => $this->creditPackage->name,
                'price_vnd' => (float) $this->creditPackage->price_vnd,
                'credit_amount' => (int) $this->creditPackage->credit_amount,
            ]),
            'amount_paid' => (float) $this->amount_paid,
            'received_amount' => (float) $this->received_amount,
            'payment_method' => $this->payment_method,
            'payment_status' => $effectiveStatus,
            'is_expired' => $isExpired,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'ttl_seconds' => $ttlSeconds,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'qr' => $qr,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

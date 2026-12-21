<?php

namespace App\Http\Resources\Admin;

use App\Models\PaymentWebhookLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentWebhookLog */
class AdminWebhookLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'transaction_code' => $this->transaction_code,
            'order_code' => $this->order_code,
            'user_subscription_id' => $this->user_subscription_id,
            'transfer_type' => $this->transfer_type,
            'receiving_account' => $this->receiving_account,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'ip_address' => $this->ip_address,
            'payload_json' => $this->payload_json,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

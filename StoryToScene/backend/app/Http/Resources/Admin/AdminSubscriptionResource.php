<?php

namespace App\Http\Resources\Admin;

use App\Models\UserSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserSubscription */
class AdminSubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->full_name,
                'email' => $this->user->email,
            ] : null),
            'plan' => $this->whenLoaded('plan', fn () => $this->plan ? [
                'id' => $this->plan->id,
                'code' => $this->plan->code,
                'name' => $this->plan->name,
                'price_vnd' => (float) $this->plan->price_vnd,
                'duration_days' => (int) $this->plan->duration_days,
                'included_video_credits' => (int) $this->plan->included_video_credits,
            ] : null),
            'amount_paid' => (float) $this->amount_paid,
            'received_amount' => (float) $this->received_amount,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'transaction_code' => $this->transaction_code,
            'start_date' => $this->start_date?->toIso8601String(),
            'end_date' => $this->end_date?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'gateway_payload_json' => $this->gateway_payload_json,
            'transactions' => $this->whenLoaded('transactions', fn () => $this->transactions->map(fn ($tx) => [
                'id' => $tx->id,
                'transaction_code' => $tx->transaction_code,
                'amount' => (float) $tx->amount,
                'ip_address' => $tx->ip_address,
                'received_at' => $tx->received_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

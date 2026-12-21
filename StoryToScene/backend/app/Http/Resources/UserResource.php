<?php

namespace App\Http\Resources;

use App\Models\UserSubscription;
use App\Services\Ai\AiQuotaService;
use App\Services\Project\ProjectService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Tính toán & đồng bộ hạn mức/hết hạn gói trước khi đọc số dư ví để trả về nhất quán
        $aiQuota = app(AiQuotaService::class)->formatQuotaSummary($this->resource);
        $projectQuota = app(ProjectService::class)->getProjectQuota($this->resource);

        $activeSubscription = UserSubscription::query()
            ->with('plan')
            ->where('user_id', $this->id)
            ->where('payment_status', UserSubscription::STATUS_PAID)
            ->whereNotNull('end_date')
            ->where('end_date', '>', now())
            ->orderByDesc('end_date')
            ->first();

        return [
            'id' => $this->id,
            'name' => $this->full_name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_url,
            'role' => $this->role,
            'has_password' => is_string($this->password) && $this->password !== '',
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_recovery_codes_remaining' => count($this->two_factor_recovery_codes ?? []),
            'wallet' => $this->whenLoaded(
                'creditWallet',
                fn () => $this->creditWallet === null
                    ? null
                    : new CreditWalletResource($this->creditWallet),
            ),
            'active_subscription' => $activeSubscription === null ? null : [
                'plan_code' => $activeSubscription->plan?->code ?? $aiQuota['plan_code'],
                'plan_name' => $activeSubscription->plan?->name ?? $aiQuota['plan_name'],
                'price_vnd' => (float) ($activeSubscription->plan?->price_vnd ?? 0),
                'start_date' => $activeSubscription->start_date?->toIso8601String(),
                'end_date' => $activeSubscription->end_date?->toIso8601String(),
            ],
            'ai_quota' => $aiQuota,
            'project_quota' => $projectQuota,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

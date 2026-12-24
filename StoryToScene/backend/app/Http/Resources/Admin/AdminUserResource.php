<?php

namespace App\Http\Resources\Admin;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;

/**
 * Biến đổi bản ghi User cho danh sách Quản trị (/api/admin/users).
 * Khớp dữ liệu hiển thị: hồ sơ, xác minh email, Google, vai trò, 2FA, gói & ví credit,
 * đăng nhập gần nhất + IP, trạng thái (Active / Suspended / Banned / Trashed) và online.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $plan = $this->resolvePlan();
        $wallet = $this->relationLoaded('creditWallet') ? $this->creditWallet : null;

        $planCredits = (int) ($wallet?->plan_credits ?? 0);
        $usableCredits = (int) ($wallet?->usable_credits ?? 0);
        $heldCredits = (int) ($wallet?->held_credits ?? 0) + (int) ($wallet?->held_plan_credits ?? 0);

        return [
            'id' => $this->id,
            'name' => $this->full_name ?: $this->email,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_url,
            'role' => $this->role ?? User::ROLE_USER,
            'status' => $this->status ?? User::STATUS_ACTIVE,
            'is_trashed' => $this->trashed(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'email_verified' => $this->email_verified_at !== null,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'has_google' => is_string($this->google_id) && $this->google_id !== '',
            'has_password' => is_string($this->password) && $this->password !== '',
            'auth_method' => $this->authMethod(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_enabled_at' => $this->two_factor_enabled_at?->toIso8601String(),
            'is_online' => $this->isOnline(),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'last_login_ip' => $this->last_login_ip,
            'plan' => $plan ? [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
            ] : [
                'id' => null,
                'code' => 'free',
                'name' => 'Free',
            ],
            'credits' => [
                'available' => $planCredits + $usableCredits,
                'plan_credits' => $planCredits,
                'usable_credits' => $usableCredits,
                'held_credits' => $heldCredits,
            ],
            'projects_count' => (int) ($this->projects_count ?? 0),
            'active_tokens_count' => (int) ($this->active_tokens_count ?? 0),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    protected function resolvePlan(): ?Plan
    {
        if ($this->relationLoaded('quota') && $this->quota?->relationLoaded('currentPlan') && $this->quota->currentPlan) {
            return $this->quota->currentPlan;
        }

        $cacheKey = 'admin_users:default_free_plan';
        $cached = Cache::get($cacheKey);
        if ($cached !== null && ! is_array($cached)) {
            Cache::forget($cacheKey);
            $cached = null;
        }

        if ($cached === null) {
            $cached = Cache::remember($cacheKey, 60, static function (): ?array {
                $plan = Plan::query()->whereRaw('LOWER(code) = ?', ['free'])->first()
                    ?? Plan::query()->orderBy('price_vnd')->first();

                return $plan?->getAttributes();
            });
        }

        if (! is_array($cached)) {
            return null;
        }

        return (new Plan)->newFromBuilder($cached);
    }
}

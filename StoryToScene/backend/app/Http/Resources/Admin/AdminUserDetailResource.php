<?php

namespace App\Http\Resources\Admin;

use App\Models\ActivityLog;
use App\Models\CreditTransaction;
use App\Models\Project;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Http\Request;

/**
 * Chi tiết hồ sơ người dùng cho Modal 3 tab ở trang quản trị:
 *  - Bảo mật & Phiên đăng nhập
 *  - Gói dịch vụ, Hạn mức & Ví Credit
 *  - Dự án & Nhật ký hoạt động
 *
 * @mixin User
 */
class AdminUserDetailResource extends AdminUserResource
{
    public function toArray(Request $request): array
    {
        $base = parent::toArray($request);
        $plan = $this->resolvePlan();
        $quota = $this->relationLoaded('quota') ? $this->quota : null;
        $wallet = $this->relationLoaded('creditWallet') ? $this->creditWallet : null;

        return [
            ...$base,
            'password_changed_at' => $this->password_changed_at?->toIso8601String(),
            'two_factor_recovery_codes_remaining' => count($this->two_factor_recovery_codes ?? []),
            'quota' => [
                'plan' => $plan ? [
                    'id' => $plan->id,
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'price_vnd' => (float) $plan->price_vnd,
                    'duration_days' => (int) $plan->duration_days,
                    'max_active_projects' => (int) $plan->max_active_projects,
                    'max_story_words' => (int) $plan->max_story_words,
                    'daily_ai_chats_limit' => (int) $plan->daily_ai_chats_limit,
                    'daily_std_images_limit' => (int) $plan->daily_std_images_limit,
                    'daily_prem_images_limit' => (int) $plan->daily_prem_images_limit,
                    'voice_chars_per_cycle' => (int) $plan->voice_chars_per_cycle,
                    'included_video_credits' => (int) ($plan->included_video_credits ?? 0),
                ] : null,
                'cycle_start_date' => $quota?->cycle_start_date?->toDateString(),
                'cycle_end_date' => $quota?->cycle_end_date?->toDateString(),
                'used_ai_chats' => (int) ($quota?->used_ai_chats ?? 0),
                'used_voice_chars' => (int) ($quota?->used_voice_chars ?? 0),
                'used_std_images_today' => (int) ($quota?->used_std_images_today ?? 0),
                'used_prem_images_today' => (int) ($quota?->used_prem_images_today ?? 0),
                'last_daily_reset' => $quota?->last_daily_reset?->toDateString(),
                'used_active_projects' => (int) ($this->projects_count ?? 0),
            ],
            'wallet' => [
                'id' => $wallet?->id,
                'plan_credits' => (int) ($wallet?->plan_credits ?? 0),
                'held_plan_credits' => (int) ($wallet?->held_plan_credits ?? 0),
                'usable_credits' => (int) ($wallet?->usable_credits ?? 0),
                'held_credits' => (int) ($wallet?->held_credits ?? 0),
                'available_credits' => (int) ($wallet?->availableCredits() ?? 0),
                'updated_at' => $wallet?->updated_at?->toIso8601String(),
            ],
            'recent_subscriptions' => $this->whenLoaded('userSubscriptions', function () {
                return $this->userSubscriptions->map(fn (UserSubscription $sub) => [
                    'id' => $sub->id,
                    'order_code' => $sub->order_code,
                    'plan_name' => $sub->plan?->name,
                    'plan_code' => $sub->plan?->code,
                    'amount_paid' => (float) $sub->amount_paid,
                    'payment_method' => $sub->payment_method,
                    'payment_status' => $sub->payment_status,
                    'start_date' => $sub->start_date?->toIso8601String(),
                    'end_date' => $sub->end_date?->toIso8601String(),
                    'created_at' => $sub->created_at?->toIso8601String(),
                ])->values();
            }, []),
            'recent_credit_transactions' => $this->resource->getAttribute('recent_credit_transactions') ?? [],
            'recent_projects' => $this->whenLoaded('projects', function () {
                return $this->projects->map(fn (Project $project) => [
                    'id' => $project->id,
                    'title' => $project->title,
                    'project_type' => $project->project_type,
                    'status' => $project->status,
                    'word_count' => (int) ($project->word_count ?? 0),
                    'created_at' => $project->created_at?->toIso8601String(),
                    'updated_at' => $project->updated_at?->toIso8601String(),
                ])->values();
            }, []),
            'recent_activities' => $this->whenLoaded('activityLogs', function () {
                return $this->activityLogs->map(fn (ActivityLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'entity_name' => $log->entity_name,
                    'entity_id' => $log->entity_id,
                    'project_id' => $log->project_id,
                    'ip_address' => $log->ip_address,
                    'meta_json' => $log->meta_json,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values();
            }, []),
        ];
    }

    /** @param iterable<CreditTransaction> $transactions */
    public static function formatTransactions(iterable $transactions): array
    {
        $items = [];
        foreach ($transactions as $tx) {
            $items[] = [
                'id' => $tx->id,
                'type' => $tx->type,
                'plan_credits_change' => (int) $tx->plan_credits_change,
                'usable_credits_change' => (int) $tx->usable_credits_change,
                'plan_credits_after' => (int) $tx->plan_credits_after,
                'usable_credits_after' => (int) $tx->usable_credits_after,
                'created_at' => $tx->created_at?->toIso8601String(),
            ];
        }

        return $items;
    }
}

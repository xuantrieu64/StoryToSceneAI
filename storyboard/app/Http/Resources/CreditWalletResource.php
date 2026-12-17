<?php

namespace App\Http\Resources;

use App\Services\Billing\CreditWalletService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreditWalletResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $planCredits = (int) ($this->plan_credits ?? 0);
        $heldPlanCredits = (int) ($this->held_plan_credits ?? 0);
        $usableCredits = (int) $this->usable_credits;
        $heldCredits = (int) $this->held_credits;
        $availableCredits = $planCredits + $usableCredits;
        $totalHeldCredits = $heldPlanCredits + $heldCredits;

        return [
            'id' => $this->id,
            'plan_credits' => $planCredits,
            'held_plan_credits' => $heldPlanCredits,
            'usable_credits' => $usableCredits,
            'held_credits' => $heldCredits,
            'available_credits' => $availableCredits,
            'total_balance' => $availableCredits + $totalHeldCredits,
            'video_credits_per_shot' => CreditWalletService::VIDEO_CREDITS_PER_SHOT,
            'updated_at' => $this->updated_at,
        ];
    }
}

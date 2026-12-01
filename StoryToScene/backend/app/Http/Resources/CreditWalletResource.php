<?php

namespace App\Http\Resources;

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
        return [
            'id' => $this->id,
            'usable_credits' => (int) $this->usable_credits,
            'held_credits' => (int) $this->held_credits,
            'total_balance' => (int) ($this->usable_credits + $this->held_credits),
            'updated_at' => $this->updated_at,
        ];
    }
}
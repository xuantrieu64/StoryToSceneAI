<?php

namespace App\Http\Requests\Admin;

use App\Models\Plan;

class UpdateAdminPlanRequest extends AdminPlanFormRequest
{
    public function rules(): array
    {
        /** @var Plan|null $plan */
        $plan = $this->route('plan');

        return $this->sharedRules($plan?->id);
    }
}

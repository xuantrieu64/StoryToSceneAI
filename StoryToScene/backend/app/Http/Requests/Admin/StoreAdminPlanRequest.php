<?php

namespace App\Http\Requests\Admin;

class StoreAdminPlanRequest extends AdminPlanFormRequest
{
    public function rules(): array
    {
        return $this->sharedRules();
    }
}

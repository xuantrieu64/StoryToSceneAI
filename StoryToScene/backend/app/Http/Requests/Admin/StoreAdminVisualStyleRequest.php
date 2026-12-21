<?php

namespace App\Http\Requests\Admin;

class StoreAdminVisualStyleRequest extends AdminStyleFormRequest
{
    public function rules(): array
    {
        return $this->sharedRules('visual_styles', 'style_prompt');
    }
}

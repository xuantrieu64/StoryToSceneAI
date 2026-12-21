<?php

namespace App\Http\Requests\Admin;

class StoreAdminStorytellingStyleRequest extends AdminStyleFormRequest
{
    public function rules(): array
    {
        return $this->sharedRules('storytelling_styles', 'narration_prompt');
    }
}

<?php

namespace App\Http\Requests\Admin;

class StoreAdminVoiceRequest extends AdminVoiceFormRequest
{
    public function rules(): array
    {
        return $this->sharedRules();
    }
}

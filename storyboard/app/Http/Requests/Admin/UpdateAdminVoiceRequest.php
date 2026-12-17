<?php

namespace App\Http\Requests\Admin;

use App\Models\TtsVoice;

class UpdateAdminVoiceRequest extends AdminVoiceFormRequest
{
    public function rules(): array
    {
        /** @var TtsVoice|null $voice */
        $voice = $this->route('voice');

        return $this->sharedRules($voice?->id);
    }
}

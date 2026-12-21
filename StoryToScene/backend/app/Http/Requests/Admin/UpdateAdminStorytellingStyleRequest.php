<?php

namespace App\Http\Requests\Admin;

use App\Models\StorytellingStyle;

class UpdateAdminStorytellingStyleRequest extends AdminStyleFormRequest
{
    public function rules(): array
    {
        /** @var StorytellingStyle|null $style */
        $style = $this->route('storytellingStyle');

        return $this->sharedRules('storytelling_styles', 'narration_prompt', $style?->id);
    }
}

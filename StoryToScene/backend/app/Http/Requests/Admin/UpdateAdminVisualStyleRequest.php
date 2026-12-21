<?php

namespace App\Http\Requests\Admin;

use App\Models\VisualStyle;

class UpdateAdminVisualStyleRequest extends AdminStyleFormRequest
{
    public function rules(): array
    {
        /** @var VisualStyle|null $style */
        $style = $this->route('visualStyle');

        return $this->sharedRules('visual_styles', 'style_prompt', $style?->id);
    }
}

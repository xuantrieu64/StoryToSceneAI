<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisualStyleResource extends JsonResource
{
    public function toArray(Request $request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'image_url' => $this->image_url,
            'description' => $this->description,
            'style_prompt' => $this->style_prompt,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}

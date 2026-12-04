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
            'sample_image_url' => $this->sample_image_url,
            'description' => $this->description,
        ];
    }
}
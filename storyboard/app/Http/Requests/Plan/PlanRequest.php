<?php

namespace App\Http\Requests\Plan;

use Illuminate\Foundation\Http\FormRequest;

class PlanRequest extends FormRequest
{
    public function authorize(): bool 
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'price_vnd' => 'required|numeric|min:0',
            'duration_days' =>  'required|numeric|min:0',
            'max_active_project' => 'required|numeric|min:0',
            'max_story_words' => 'required|numeric|min:0',
            'max_script_chars' => 'required|numeric|min:0',
            'daily_ai_chats_limit' => 'required|numeric|min:0',
            'daily_std_images_limit' => 'required|numeric|min:0',
            'daily_prem_images_limit' => 'required|numeric|min:0',
            'voice_chars_per_cycle' => 'required|numeric|min:0',
            'is_active' => 'required|boolean'
        ];
    }
}

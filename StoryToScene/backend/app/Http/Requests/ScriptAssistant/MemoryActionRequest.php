<?php

namespace App\Http\Requests\ScriptAssistant;

use Illuminate\Foundation\Http\FormRequest;

class MemoryActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:reconnect,clearMessages,clearSummary,clearAll'],
        ];
    }
}

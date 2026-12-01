<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromptTemplate extends Model
{
    use HasFactory;

    protected $table = 'prompt_templates';

    public $timestamps = false;

    protected $fillable = [
        'template_code',
        'system_prompt',
        'user_prompt_template',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
        ];
    }

}

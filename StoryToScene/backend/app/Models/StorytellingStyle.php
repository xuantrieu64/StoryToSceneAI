<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class StorytellingStyle extends Model
{
    use HasFactory;

    protected $table = 'storytelling_styles';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'image_url',
        'image_public_id',
        'description',
        'narration_prompt',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'storytelling_style_id');
    }

}

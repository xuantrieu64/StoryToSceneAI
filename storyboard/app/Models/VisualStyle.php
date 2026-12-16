<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class VisualStyle extends Model
{
    use HasFactory;

    protected $table = 'visual_styles';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'image_url',
        'image_public_id',
        'description',
        'style_prompt',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'visual_style_id');
    }

}

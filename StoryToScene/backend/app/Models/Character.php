<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Character extends Model
{
    use HasFactory;

    protected $table = 'characters';

    public const UPDATED_AT = null;

    protected $fillable = [
        'project_id',
        'name',
        'role_type',
        'description',
        'approved_image_id',
        'is_appearance_locked',
        'visual_prompt',
        'lock_metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'approved_image_id' => 'integer',
            'is_appearance_locked' => 'boolean',
            'lock_metadata_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(CharacterImage::class, 'character_id');
    }

}

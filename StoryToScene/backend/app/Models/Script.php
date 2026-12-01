<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Script extends Model
{
    use HasFactory;

    protected $table = 'scripts';

    protected $fillable = [
        'project_id',
        'chapter_id',
        'episode_number',
        'title',
        'format_style',
        'scene_heading',
        'current_active_version_id',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'chapter_id' => 'integer',
            'episode_number' => 'integer',
            'current_active_version_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }

    public function currentActiveVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'current_active_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ScriptVersion::class, 'script_id');
    }

}

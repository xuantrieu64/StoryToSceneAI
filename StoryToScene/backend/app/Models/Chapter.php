<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Chapter extends Model
{
    use HasFactory;

    protected $table = 'chapters';

    public const UPDATED_AT = null;

    protected $fillable = [
        'project_id',
        'episode_number',
        'chapter_number',
        'title',
        'content',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'episode_number' => 'integer',
            'chapter_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'chapter_id');
    }

    public function scripts(): HasMany
    {
        return $this->hasMany(Script::class, 'chapter_id');
    }

    public function storyboards(): HasMany
    {
        return $this->hasMany(Storyboard::class, 'chapter_id');
    }

}

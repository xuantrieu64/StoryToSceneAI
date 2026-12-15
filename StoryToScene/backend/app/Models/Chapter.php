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

    protected $fillable = [
        'project_id',
        'episode_id',
        'chapter_number',
        'section_type',
        'title',
        'content',
        'summary',
        'word_count',
        'events_analyzed_at',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'episode_id' => 'integer',
            'chapter_number' => 'integer',
            'word_count' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'events_analyzed_at' => 'datetime',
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

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id');
    }

}

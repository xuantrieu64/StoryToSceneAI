<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasFactory;

    protected $table = 'projects';

    protected $fillable = [
        'user_id',
        'project_type',
        'title',
        'genre_id',
        'visual_style_id',
        'storytelling_style_id',
        'target_language',
        'aspect_ratio',
        'original_story_text',
        'summary',
        'word_count',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'genre_id' => 'integer',
            'visual_style_id' => 'integer',
            'storytelling_style_id' => 'integer',
            'word_count' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function genre(): BelongsTo
    {
        return $this->belongsTo(Genre::class, 'genre_id');
    }

    public function visualStyle(): BelongsTo
    {
        return $this->belongsTo(VisualStyle::class, 'visual_style_id');
    }

    public function storytellingStyle(): BelongsTo
    {
        return $this->belongsTo(StorytellingStyle::class, 'storytelling_style_id');
    }

    public function context(): HasOne
    {
        return $this->hasOne(ProjectContext::class, 'project_id');
    }

    public function storySources(): HasMany
    {
        return $this->hasMany(StorySource::class, 'project_id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class, 'project_id');
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'project_id');
    }

    public function storyOutlines(): HasMany
    {
        return $this->hasMany(StoryOutline::class, 'project_id');
    }

    public function adaptationStrategy(): HasOne
    {
        return $this->hasOne(AdaptationStrategy::class, 'project_id');
    }

    public function scripts(): HasMany
    {
        return $this->hasMany(Script::class, 'project_id');
    }

    public function characters(): HasMany
    {
        return $this->hasMany(Character::class, 'project_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'project_id');
    }

    public function props(): HasMany
    {
        return $this->hasMany(Prop::class, 'project_id');
    }

    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class, 'project_id');
    }

}

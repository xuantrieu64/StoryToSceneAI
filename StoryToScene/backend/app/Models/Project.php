<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'projects';

    protected $fillable = [
        'user_id',
        'project_type',
        'title',
        'genre',
        'visual_style_id',
        'storytelling_style_id',
        'target_language',
        'aspect_ratio',
        'summary',
        'logline',
        'word_count',
        'narrator_tts_voice_id',
        'narrator_voice_speed',
        'cover_image_url',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'visual_style_id' => 'integer',
            'storytelling_style_id' => 'integer',
            'narrator_tts_voice_id' => 'integer',
            'word_count' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function visualStyle(): BelongsTo
    {
        return $this->belongsTo(VisualStyle::class, 'visual_style_id');
    }

    public function storytellingStyle(): BelongsTo
    {
        return $this->belongsTo(StorytellingStyle::class, 'storytelling_style_id');
    }

    public function narratorVoice(): BelongsTo
    {
        return $this->belongsTo(TtsVoice::class, 'narrator_tts_voice_id');
    }

    public function projectContext(): HasOne
    {
        return $this->hasOne(ProjectContext::class, 'project_id');
    }

    public function context(): HasOne
    {
        return $this->hasOne(ProjectContext::class, 'project_id');
    }

    public function storySource(): HasOne
    {
        return $this->hasOne(StorySource::class, 'project_id');
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class, 'project_id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class, 'project_id');
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class, 'project_id');
    }

    public function adaptationStrategy(): HasOne
    {
        return $this->hasOne(AdaptationStrategy::class, 'project_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ProjectAsset::class, 'project_id');
    }

    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class, 'project_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AdaptationStrategy extends Model
{
    use HasFactory;

    protected $table = 'adaptation_strategies';

    protected $fillable = [
        'project_id',
        'target_episode_count',
        'episode_min_seconds',
        'episode_max_seconds',
        'pacing',
        'narrative_voice',
        'retained_elements',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'target_episode_count' => 'integer',
            'episode_min_seconds' => 'integer',
            'episode_max_seconds' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

}

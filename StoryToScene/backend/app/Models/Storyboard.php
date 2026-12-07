<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Storyboard extends Model
{
    use HasFactory;

    protected $table = 'storyboards';

    protected $fillable = [
        'script_version_id',
        'episode_id',
        'total_scenes',
        'total_shots',
        'total_duration_seconds',
        'director_plan_json',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'script_version_id' => 'integer',
            'episode_id' => 'integer',
            'total_scenes' => 'integer',
            'total_shots' => 'integer',
            'total_duration_seconds' => 'decimal:2',
            'director_plan_json' => 'array',
            'generated_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function scriptVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'script_version_id');
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class, 'storyboard_id');
    }

    public function finalVideoRenders(): HasMany
    {
        return $this->hasMany(FinalVideoRender::class, 'storyboard_id');
    }

}

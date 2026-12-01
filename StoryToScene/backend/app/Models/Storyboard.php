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

    public const UPDATED_AT = null;

    protected $fillable = [
        'script_version_id',
        'chapter_id',
        'event_id',
        'title',
        'total_scenes',
        'total_shots',
        'total_duration_seconds',
        'is_outdated',
    ];

    protected function casts(): array
    {
        return [
            'script_version_id' => 'integer',
            'chapter_id' => 'integer',
            'event_id' => 'integer',
            'total_scenes' => 'integer',
            'total_shots' => 'integer',
            'total_duration_seconds' => 'decimal:2',
            'is_outdated' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function scriptVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'script_version_id');
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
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

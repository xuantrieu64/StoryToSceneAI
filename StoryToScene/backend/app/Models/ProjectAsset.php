<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectAsset extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'asset_type',
        'name',
        'role_type',
        'description',
        'visual_prompt',
        'is_locked',
        'approved_image_id',
        'lock_metadata_json',
        'tts_voice_id',
        'voice_speed',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'is_locked' => 'boolean',
            'approved_image_id' => 'integer',
            'lock_metadata_json' => 'array',
            'tts_voice_id' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProjectAssetImage::class, 'asset_id');
    }

    public function approvedImage(): BelongsTo
    {
        return $this->belongsTo(ProjectAssetImage::class, 'approved_image_id');
    }

    public function ttsVoice(): BelongsTo
    {
        return $this->belongsTo(TtsVoice::class, 'tts_voice_id');
    }

    public function shots(): BelongsToMany
    {
        return $this->belongsToMany(Shot::class, 'shot_assets', 'asset_id', 'shot_id');
    }
}

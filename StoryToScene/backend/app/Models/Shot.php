<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Shot extends Model
{
    use HasFactory;

    protected $table = 'shots';

    public const UPDATED_AT = null;

    protected $fillable = [
        'storyboard_id',
        'scene_id',
        'shot_number',
        'order_index',
        'action_description',
        'visual_prompt',
        'shot_size',
        'camera_movement',
        'dialogue',
        'speaker_name',
        'sound_fx_description',
        'duration_seconds',
        'active_image_variant_id',
        'active_video_variant_id',
        'active_audio_line_id',
    ];

    protected function casts(): array
    {
        return [
            'storyboard_id' => 'integer',
            'scene_id' => 'integer',
            'shot_number' => 'integer',
            'order_index' => 'float',
            'duration_seconds' => 'decimal:2',
            'active_image_variant_id' => 'integer',
            'active_video_variant_id' => 'integer',
            'active_audio_line_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'storyboard_id');
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class, 'scene_id');
    }

    public function activeImageVariant(): BelongsTo
    {
        return $this->belongsTo(ShotImageVariant::class, 'active_image_variant_id');
    }

    public function activeVideoVariant(): BelongsTo
    {
        return $this->belongsTo(ShotVideoVariant::class, 'active_video_variant_id');
    }

    public function activeAudioLine(): BelongsTo
    {
        return $this->belongsTo(ShotAudioLine::class, 'active_audio_line_id');
    }

    public function imageVariants(): HasMany
    {
        return $this->hasMany(ShotImageVariant::class, 'shot_id');
    }

    public function audioLines(): HasMany
    {
        return $this->hasMany(ShotAudioLine::class, 'shot_id');
    }

    public function videoVariants(): HasMany
    {
        return $this->hasMany(ShotVideoVariant::class, 'shot_id');
    }

}

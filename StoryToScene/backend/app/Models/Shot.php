<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shot extends Model
{
    use HasFactory;

    protected $table = 'shots';

    protected $fillable = [
        'storyboard_id',
        'scene_id',
        'shot_number',
        'order_index',
        'description',
        'visual_prompt',
        'motion_prompt',
        'shot_size',
        'camera_movement',
        'transition',
        'dialogue_kind',
        'speaker_asset_id',
        'speaker_name',
        'dialogue_text',
        'delivery',
        'sound_fx_description',
        'duration_seconds',
        'active_image_variant_id',
        'active_video_variant_id',
        'active_audio_id',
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
            'active_audio_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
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

    public function activeAudio(): BelongsTo
    {
        return $this->belongsTo(ShotAudio::class, 'active_audio_id');
    }

    public function imageVariants(): HasMany
    {
        return $this->hasMany(ShotImageVariant::class, 'shot_id');
    }

    public function audios(): HasMany
    {
        return $this->hasMany(ShotAudio::class, 'shot_id');
    }

    public function videoVariants(): HasMany
    {
        return $this->hasMany(ShotVideoVariant::class, 'shot_id');
    }

    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(ProjectAsset::class, 'shot_assets', 'shot_id', 'asset_id');
    }
}

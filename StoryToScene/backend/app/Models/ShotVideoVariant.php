<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShotVideoVariant extends Model
{
    use HasFactory;

    protected $table = 'shot_video_variants';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'source_image_variant_id',
        'ai_model_id',
        'video_url',
        'cloudinary_public_id',
        'motion_prompt_used',
        'duration_seconds',
        'credits_consumed',
        'clip_key',
        'ai_job_id',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'source_image_variant_id' => 'integer',
            'ai_model_id' => 'integer',
            'duration_seconds' => 'decimal:2',
            'credits_consumed' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'shot_id');
    }

    public function sourceImageVariant(): BelongsTo
    {
        return $this->belongsTo(ShotImageVariant::class, 'source_image_variant_id');
    }

    public function aiModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}

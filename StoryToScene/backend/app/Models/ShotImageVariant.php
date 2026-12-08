<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ShotImageVariant extends Model
{
    use HasFactory;

    protected $table = 'shot_image_variants';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'image_url',
        'cloudinary_public_id',
        'prompt_used',
        'tier',
        'reference_image_ids_json',
        'ai_job_id',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'reference_image_ids_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'shot_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

}

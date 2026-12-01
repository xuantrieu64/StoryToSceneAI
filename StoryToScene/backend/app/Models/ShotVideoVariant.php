<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ShotVideoVariant extends Model
{
    use HasFactory;

    protected $table = 'shot_video_variants';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'video_url',
        'motion_prompt_used',
        'credits_consumed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'credits_consumed' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'shot_id');
    }

}

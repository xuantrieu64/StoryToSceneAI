<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ShotAudioLine extends Model
{
    use HasFactory;

    protected $table = 'shot_audio_lines';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'audio_url',
        'voice_code',
        'speed_rate',
        'char_count',
        'audio_duration_seconds',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'char_count' => 'integer',
            'audio_duration_seconds' => 'decimal:2',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'shot_id');
    }

}

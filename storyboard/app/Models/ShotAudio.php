<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShotAudio extends Model
{
    use HasFactory;

    protected $table = 'shot_audios';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'audio_url',
        'cloudinary_public_id',
        'tts_voice_id',
        'speed_rate',
        'source_text_hash',
        'char_count',
        'audio_duration_seconds',
        'ai_job_id',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'tts_voice_id' => 'integer',
            'char_count' => 'integer',
            'audio_duration_seconds' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function voice(): BelongsTo
    {
        return $this->belongsTo(TtsVoice::class, 'tts_voice_id');
    }
}

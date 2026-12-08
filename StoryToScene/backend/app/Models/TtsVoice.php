<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TtsVoice extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'provider_voice_id',
        'label',
        'gender',
        'language',
        'preview_url',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'narrator_tts_voice_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ProjectAsset::class, 'tts_voice_id');
    }

    public function shotAudios(): HasMany
    {
        return $this->hasMany(ShotAudio::class, 'tts_voice_id');
    }
}

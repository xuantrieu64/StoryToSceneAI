<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class TtsVoice extends Model
{
    use HasFactory;

    public const GENDERS = ['female', 'male', 'neutral'];

    public const LANGUAGES = ['vi', 'en'];

    public const PROVIDERS = ['resona', 'elevenlabs', 'custom'];

    public $timestamps = false;

    protected $fillable = [
        'provider_voice_id',
        'provider',
        'label',
        'description',
        'gender',
        'language',
        'preview_url',
        'sort_order',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public static function hasMetadataColumns(): bool
    {
        $cacheKey = 'schema:tts_voices:has_metadata';
        $cached = Cache::get($cacheKey);
        if (is_bool($cached)) {
            return $cached;
        }

        $exists = Schema::hasColumns('tts_voices', ['provider', 'description', 'created_at', 'updated_at']);
        Cache::put($cacheKey, $exists, $exists ? now()->addHours(6) : now()->addSeconds(5));

        return $exists;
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

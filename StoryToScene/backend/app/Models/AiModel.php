<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    use HasFactory;

    public const TASK_CHAT = 'chat';

    public const TASK_PORTRAIT = 'portrait';

    public const TASK_FRAME = 'frame';

    public const TASK_TTS = 'tts';

    public const TASK_VIDEO = 'video';

    public const TASK_EXPORT = 'export';

    public const TASK_TYPES = [
        self::TASK_CHAT,
        self::TASK_PORTRAIT,
        self::TASK_FRAME,
        self::TASK_TTS,
        self::TASK_VIDEO,
        self::TASK_EXPORT,
    ];

    protected $table = 'ai_models';

    public $timestamps = false;

    protected $fillable = [
        'provider_id',
        'model_code',
        'display_name',
        'model_type',
        'task_type',
        'driver_key',
        'is_default_for_task',
        'tier',
        'credits_per_unit',
        'provider_cost_vnd',
        'margin_pct',
        'pricing_unit',
        'config_json',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'integer',
            'is_default_for_task' => 'boolean',
            'credits_per_unit' => 'integer',
            'provider_cost_vnd' => 'decimal:2',
            'margin_pct' => 'decimal:4',
            'config_json' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function isFreeTest(): bool
    {
        return ((int) $this->credits_per_unit <= 0 && (float) ($this->provider_cost_vnd ?? 0) <= 0)
            || (bool) ($this->config_json['is_free_test'] ?? false);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }
}

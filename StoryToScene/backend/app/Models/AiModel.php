<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    use HasFactory;

    protected $table = 'ai_models';

    public $timestamps = false;

    protected $fillable = [
        'provider_id',
        'model_code',
        'display_name',
        'model_type',
        'tier',
        'credits_per_unit',
        'pricing_unit',
        'config_json',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'integer',
            'credits_per_unit' => 'integer',
            'config_json' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function isFreeTest(): bool
    {
        return (int) $this->credits_per_unit <= 0
            || (bool) ($this->config_json['is_free_test'] ?? false);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }
}

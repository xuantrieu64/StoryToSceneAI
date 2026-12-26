<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProvider extends Model
{
    use HasFactory;

    public const HEALTH_OK = 'ok';

    public const HEALTH_LOW_CREDIT = 'low_credit';

    public const HEALTH_ERROR = 'error';

    public const HEALTH_DISABLED = 'disabled';

    protected $table = 'ai_providers';

    public $timestamps = false;

    protected $fillable = [
        'provider_name',
        'is_active',
        'monthly_budget_vnd',
        'used_budget_vnd',
        'alert_threshold_pct',
        'health_status',
        'last_error_message',
        'budget_reset_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'monthly_budget_vnd' => 'decimal:2',
            'used_budget_vnd' => 'decimal:2',
            'alert_threshold_pct' => 'decimal:4',
            'budget_reset_at' => 'datetime',
        ];
    }

    public function remainingBudgetVnd(): ?float
    {
        if ($this->monthly_budget_vnd === null) {
            return null;
        }

        return max(0.0, round((float) $this->monthly_budget_vnd - (float) $this->used_budget_vnd, 2));
    }

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'provider_id');
    }

    public function jobAttempts(): HasMany
    {
        return $this->hasMany(AiJobAttempt::class, 'provider_id');
    }
}

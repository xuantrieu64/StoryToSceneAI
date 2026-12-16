<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AiJobAttempt extends Model
{
    use HasFactory;

    protected $table = 'ai_job_attempts';

    public $timestamps = false;

    protected $fillable = [
        'job_id',
        'attempt_number',
        'provider_id',
        'response_code',
        'error_message',
        'execution_time_ms',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'provider_id' => 'integer',
            'execution_time_ms' => 'integer',
            'attempted_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'job_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

}

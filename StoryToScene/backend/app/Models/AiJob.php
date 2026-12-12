<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiJob extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_jobs';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'project_id',
        'ai_model_id',
        'job_type',
        'subject_type',
        'subject_id',
        'status',
        'progress',
        'payload_json',
        'result_json',
        'error_message',
        'external_job_id',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'project_id' => 'integer',
            'ai_model_id' => 'integer',
            'subject_id' => 'integer',
            'progress' => 'integer',
            'payload_json' => 'array',
            'result_json' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AiJobAttempt::class, 'job_id');
    }

}

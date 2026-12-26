<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalVideoRender extends Model
{
    use HasFactory;

    protected $table = 'final_video_renders';

    protected $fillable = [
        'user_id',
        'storyboard_id',
        'ai_model_id',
        'manifest_json',
        'render_status',
        'progress_percent',
        'external_job_id',
        'final_video_url',
        'srt_subtitle_url',
        'total_duration_seconds',
        'credits_consumed',
        'error_message',
        'rendered_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'storyboard_id' => 'integer',
            'ai_model_id' => 'integer',
            'manifest_json' => 'array',
            'progress_percent' => 'integer',
            'total_duration_seconds' => 'decimal:2',
            'credits_consumed' => 'integer',
            'rendered_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'storyboard_id');
    }

    public function aiModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}

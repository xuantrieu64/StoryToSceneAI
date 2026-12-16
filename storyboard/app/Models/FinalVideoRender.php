<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class FinalVideoRender extends Model
{
    use HasFactory;

    protected $table = 'final_video_renders';

    public const UPDATED_AT = null;

    protected $fillable = [
        'storyboard_id',
        'manifest_json',
        'render_status',
        'progress_percent',
        'final_video_url',
        'srt_subtitle_url',
        'total_duration_seconds',
        'error_message',
        'rendered_at',
    ];

    protected function casts(): array
    {
        return [
            'storyboard_id' => 'integer',
            'manifest_json' => 'array',
            'progress_percent' => 'integer',
            'total_duration_seconds' => 'decimal:2',
            'rendered_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'storyboard_id');
    }

}

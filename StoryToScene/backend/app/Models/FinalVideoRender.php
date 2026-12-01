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
        'final_video_url',
        'srt_subtitle_url',
        'render_status',
        'error_message',
        'rendered_at',
    ];

    protected function casts(): array
    {
        return [
            'storyboard_id' => 'integer',
            'rendered_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'storyboard_id');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    use HasFactory;

    protected $table = 'events';

    protected $fillable = [
        'chapter_id',
        'event_order',
        'description',
        'location_setting',
        'characters_json',
        'hook_level',
        'hook_note',
        'pacing',
        'estimated_seconds',
        'tags_json',
        'cinematic_meta_json',
    ];

    protected function casts(): array
    {
        return [
            'chapter_id' => 'integer',
            'event_order' => 'integer',
            'characters_json' => 'array',
            'estimated_seconds' => 'integer',
            'tags_json' => 'array',
            'cinematic_meta_json' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }
}

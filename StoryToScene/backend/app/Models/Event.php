<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    protected $table = 'events';

    public const UPDATED_AT = null;

    protected $fillable = [
        'chapter_id',
        'event_order',
        'description',
        'location_setting',
    ];

    protected function casts(): array
    {
        return [
            'chapter_id' => 'integer',
            'event_order' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'chapter_id');
    }

    public function storyboards(): HasMany
    {
        return $this->hasMany(Storyboard::class, 'event_id');
    }

}

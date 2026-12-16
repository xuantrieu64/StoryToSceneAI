<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScriptLine extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'scene_id',
        'line_order',
        'line_type',
        'speaker_name',
        'delivery',
        'content',
    ];

    protected function casts(): array
    {
        return ['scene_id' => 'integer', 'line_order' => 'integer'];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }
}

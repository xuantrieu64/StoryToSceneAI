<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ScriptDialogue extends Model
{
    use HasFactory;

    protected $table = 'script_dialogues';

    public $timestamps = false;

    protected $fillable = [
        'scene_id',
        'dialogue_order',
        'character_name',
        'dialogue_text',
    ];

    protected function casts(): array
    {
        return [
            'scene_id' => 'integer',
            'dialogue_order' => 'integer',
        ];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class, 'scene_id');
    }

}

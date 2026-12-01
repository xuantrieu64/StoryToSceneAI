<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ScriptAction extends Model
{
    use HasFactory;

    protected $table = 'script_actions';

    public $timestamps = false;

    protected $fillable = [
        'scene_id',
        'action_order',
        'action_text',
    ];

    protected function casts(): array
    {
        return [
            'scene_id' => 'integer',
            'action_order' => 'integer',
        ];
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class, 'scene_id');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Scene extends Model
{
    use HasFactory;

    protected $table = 'scenes';

    public $timestamps = false;

    protected $fillable = [
        'version_id',
        'scene_order',
        'scene_title',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'version_id' => 'integer',
            'scene_order' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'version_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ScriptAction::class, 'scene_id');
    }

    public function dialogues(): HasMany
    {
        return $this->hasMany(ScriptDialogue::class, 'scene_id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class, 'scene_id');
    }

}

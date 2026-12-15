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
        'script_version_id',
        'scene_order',
        'title',
        'description',
        'location_asset_id',
    ];

    protected function casts(): array
    {
        return [
            'script_version_id' => 'integer',
            'scene_order' => 'integer',
            'location_asset_id' => 'integer',
        ];
    }

    public function scriptVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'script_version_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ScriptLine::class, 'scene_id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class, 'scene_id');
    }

}

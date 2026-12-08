<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class ScriptVersion extends Model
{
    use HasFactory;

    protected $table = 'script_versions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'episode_id',
        'version_number',
        'source',
        'note',
        'restored_from_version_id',
        'total_char_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'episode_id' => 'integer',
            'version_number' => 'integer',
            'total_char_count' => 'integer',
            'restored_from_version_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class, 'script_version_id');
    }

}

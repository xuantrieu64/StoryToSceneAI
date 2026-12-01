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
        'script_id',
        'version_number',
        'total_char_count',
        'snapshot_json',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'script_id' => 'integer',
            'version_number' => 'integer',
            'total_char_count' => 'integer',
            'snapshot_json' => 'array',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class, 'script_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class, 'version_id');
    }

    public function storyboards(): HasMany
    {
        return $this->hasMany(Storyboard::class, 'script_version_id');
    }

}

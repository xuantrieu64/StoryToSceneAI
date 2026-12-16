<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Episode extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'episode_number',
        'title',
        'plot_twist',
        'cliffhanger',
        'active_script_version_id',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'episode_number' => 'integer',
            'active_script_version_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class);
    }

    public function scriptVersions(): HasMany
    {
        return $this->hasMany(ScriptVersion::class);
    }

    public function activeScriptVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'active_script_version_id');
    }

    public function storyboard(): HasOne
    {
        return $this->hasOne(Storyboard::class);
    }
}

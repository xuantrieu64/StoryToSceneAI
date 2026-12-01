<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class StoryOutline extends Model
{
    use HasFactory;

    protected $table = 'story_outlines';

    public const UPDATED_AT = null;

    protected $fillable = [
        'project_id',
        'episode_number',
        'plot_twist',
        'cliffhanger',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'episode_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

}

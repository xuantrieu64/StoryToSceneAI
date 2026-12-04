<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectContext extends Model
{
    use HasFactory;

    protected $table = 'project_contexts';

    public const CREATED_AT = null;

    protected $fillable = [
        'project_id',
        'era',
        'people',
        'place',
        'costume',
        'architecture',
        'signage_text',
        'life_details',
        'negative_prompt',
    ];

    protected function casts(): array
    {
        return [
            'updated_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}

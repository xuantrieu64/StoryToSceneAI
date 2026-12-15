<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ProjectContext extends Model
{
    use HasFactory;

    protected $table = 'project_contexts';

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
        'source',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'updated_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}

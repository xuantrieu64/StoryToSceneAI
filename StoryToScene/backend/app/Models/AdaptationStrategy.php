<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AdaptationStrategy extends Model
{
    use HasFactory;

    protected $table = 'adaptation_strategies';

    public $timestamps = false;

    protected $fillable = [
        'project_id',
        'aspect_ratio',
        'pacing',
        'narrative_voice',
        'retained_elements',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class StorySource extends Model
{
    use HasFactory;

    protected $table = 'story_sources';

    public $timestamps = false;

    protected $fillable = [
        'project_id',
        'file_name',
        'raw_content',
        'word_count',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'word_count' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

}

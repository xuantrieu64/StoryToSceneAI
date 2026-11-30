<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Prop extends Model
{
    use HasFactory;

    protected $table = 'props';

    public $timestamps = false;

    protected $fillable = [
        'project_id',
        'prop_name',
        'description',
        'approved_image_url',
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

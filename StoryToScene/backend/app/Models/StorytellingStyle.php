<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class StorytellingStyle extends Model
{
    use HasFactory;

    protected $table = 'storytelling_styles';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'sample_image_url',
        'description',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'storytelling_style_id');
    }

}

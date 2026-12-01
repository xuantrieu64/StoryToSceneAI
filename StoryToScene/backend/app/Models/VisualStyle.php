<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class VisualStyle extends Model
{
    use HasFactory;

    protected $table = 'visual_styles';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'sample_image_url',
        'description',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'visual_style_id');
    }

}

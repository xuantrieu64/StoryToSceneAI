<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ShotImageVariant extends Model
{
    use HasFactory;

    protected $table = 'shot_image_variants';

    public const UPDATED_AT = null;

    protected $fillable = [
        'shot_id',
        'image_url',
        'prompt_used',
        'character_image_id_used',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'shot_id' => 'integer',
            'character_image_id_used' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'shot_id');
    }

}

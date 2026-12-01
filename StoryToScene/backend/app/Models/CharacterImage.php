<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class CharacterImage extends Model
{
    use HasFactory;

    protected $table = 'character_images';

    public const UPDATED_AT = null;

    protected $fillable = [
        'character_id',
        'image_url',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'character_id' => 'integer',
            'is_approved' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'character_id');
    }

}

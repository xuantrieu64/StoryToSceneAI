<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectAssetImage extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'asset_id',
        'version_number',
        'image_url',
        'cloudinary_public_id',
        'prompt_used',
        'tier',
        'ai_job_id',
    ];

    protected function casts(): array
    {
        return [
            'asset_id' => 'integer',
            'version_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(ProjectAsset::class, 'asset_id');
    }
}

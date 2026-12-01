<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    use HasFactory;

    protected $table = 'ai_models';

    public $timestamps = false;

    protected $fillable = [
        'provider_id',
        'model_code',
        'model_type',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'integer',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

}

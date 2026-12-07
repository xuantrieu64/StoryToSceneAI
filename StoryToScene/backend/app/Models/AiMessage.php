<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    use HasFactory;

    protected $table = 'ai_messages';

    public const UPDATED_AT = null;

    protected $fillable = [
        'conversation_id',
        'sender',
        'message_text',
        'structured_data_json',
        'status',
        'ai_job_id',
    ];

    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer',
            'ai_job_id' => 'string',
            'structured_data_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

}

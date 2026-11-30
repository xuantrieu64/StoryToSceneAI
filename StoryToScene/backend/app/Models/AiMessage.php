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
    ];

    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer',
            'structured_data_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    use HasFactory;

    protected $table = 'refresh_tokens';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'family_id',
        'token_hash',
        'user_agent',
        'ip_address',
        'expires_at',
        'family_expires_at',
        'used_at',
        'revoked_at',
        'replaced_by',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'expires_at' => 'datetime',
            'family_expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
            'replaced_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

}

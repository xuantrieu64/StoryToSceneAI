<?php

namespace App\Services\Auth;

use App\Models\User;

class TokenService
{
    public const REMEMBER_TTL_DAYS = 30;

    public const SESSION_TTL_HOURS = 2;

    public const CHALLENGE_TTL_MINUTES = 10;

    /**
     * @return array{token: string, expires_at: string}
     */
    public function issueAccess(User $user, bool $remember): array
    {
        $expiresAt = $remember
            ? now()->addDays(self::REMEMBER_TTL_DAYS)
            : now()->addHours(self::SESSION_TTL_HOURS);

        $token = $user->createToken(
            $remember ? 'access-remember' : 'access-session',
            ['*'],
            $expiresAt,
        );

        return [
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{challenge_token: string, expires_at: string}
     */
    public function issueChallenge(User $user, bool $remember): array
    {
        $expiresAt = now()->addMinutes(self::CHALLENGE_TTL_MINUTES);

        $token = $user->createToken(
            '2fa-challenge',
            $remember ? ['2fa-challenge', 'remember'] : ['2fa-challenge'],
            $expiresAt,
        );

        return [
            'challenge_token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function revokeAll(User $user): void
    {
        $user->tokens()->delete();
    }

    public function revokeAllExcept(User $user, ?int $keepTokenId): void
    {
        $query = $user->tokens();
        if ($keepTokenId !== null) {
            $query->where('id', '!=', $keepTokenId);
        }
        $query->delete();
    }
}

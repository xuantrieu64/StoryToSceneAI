<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserPresenceService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ghi nhận trạng thái online của người dùng đã xác thực qua Sanctum
 * (bỏ qua challenge token 2FA và tài khoản bị khóa/xóa).
 */
class TrackUserPresence
{
    public function __construct(private readonly UserPresenceService $presence)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user instanceof User && ! $request->is('api/v1/auth/logout', 'api/auth/logout')) {
            $token = $user->currentAccessToken();
            $isChallenge = $token instanceof PersonalAccessToken && $token->can('2fa-challenge');
            if (! $isChallenge) {
                $this->presence->touch($user);
            }
        }

        return $response;
    }
}

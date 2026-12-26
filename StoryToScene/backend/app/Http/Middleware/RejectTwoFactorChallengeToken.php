<?php

namespace App\Http\Middleware;

use App\Services\Auth\AuthErrorCode;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn các token tạm `2fa-challenge` truy cập vào API chính thức khi chưa hoàn tất bước xác minh 2FA.
 */
class RejectTwoFactorChallengeToken
{
    public static function isChallengeToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken
            && in_array('2fa-challenge', $token->abilities ?? [], true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (self::isChallengeToken($token)) {
            return response()->json([
                'code' => AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                'message' => __('Phiên đăng nhập đang chờ xác minh hai lớp (2FA). Vui lòng nhập mã xác minh để tiếp tục.'),
            ], 401);
        }

        return $next($request);
    }
}

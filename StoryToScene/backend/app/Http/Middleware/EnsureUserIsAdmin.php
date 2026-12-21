<?php

namespace App\Http\Middleware;

use App\Services\Auth\AuthErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ cho tài khoản có vai trò admin và đã hoàn tất phiên đăng nhập đầy đủ đi tiếp (dùng sau auth:sanctum). */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (RejectTwoFactorChallengeToken::isChallengeToken($user?->currentAccessToken())) {
            return response()->json([
                'code' => AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                'message' => __('Phiên đăng nhập đang chờ xác minh hai lớp (2FA).'),
            ], 401);
        }

        abort_unless($user?->isAdmin(), 403, __('Bạn không có quyền quản trị.'));

        return $next($request);
    }
}

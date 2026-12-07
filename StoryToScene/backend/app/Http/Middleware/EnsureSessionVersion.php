<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\AuthErrorCode;
use App\Services\Auth\AuthException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user instanceof User) {
            throw new AuthException(AuthErrorCode::SESSION_UNAUTHENTICATED, 'Bạn chưa đăng nhập.', 401);
        }

        $userSessionVersion = (int) $user->session_version;
        $sessionVersion = $request->session()->get('auth.session_version');

        // Session mới (remember-me recaller, hoặc session vừa invalidate sau completeLogin)
        // → khởi tạo từ version hiện tại của user.
        if ($sessionVersion === null) {
            $request->session()->put('auth.session_version', $userSessionVersion);
            return $next($request);
        }

        if (!is_int($sessionVersion) || $sessionVersion !== $userSessionVersion) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw new AuthException(
                AuthErrorCode::SESSION_UNAUTHENTICATED,
                'Phiên đăng nhập đã bị thu hồi. Vui lòng đăng nhập lại.',
                401,
            );
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ cho tài khoản có vai trò admin đi tiếp (dùng sau auth:sanctum). */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isAdmin(), 403, __('Bạn không có quyền quản trị.'));

        return $next($request);
    }
}

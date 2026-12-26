<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\RejectTwoFactorChallengeToken;
use App\Http\Middleware\SetLocaleFromRequest;
use App\Http\Middleware\TrackUserPresence;
use App\Services\Auth\AuthErrorCode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::group([], __DIR__.'/../routes/seo.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxy tin cậy được cấu hình qua config/trustedproxy.php (TRUSTED_PROXIES) để tránh giả mạo X-Forwarded-For.
        // Ngôn ngữ thông báo API theo Accept-Language (vi | en) – đặt trước mọi middleware khác của nhóm api.
        $middleware->api(prepend: [SetLocaleFromRequest::class], append: [TrackUserPresence::class]);
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'full_session' => RejectTwoFactorChallengeToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => AuthErrorCode::TOO_MANY_REQUESTS,
                    'message' => __('Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.'),
                ], 429);
            }
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) {
                $status = $exception->status;

                return response()->json([
                    'code' => $status === 429 ? AuthErrorCode::TOO_MANY_REQUESTS : AuthErrorCode::VALIDATION_ERROR,
                    'message' => $status === 429
                        ? __('Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.')
                        : __('Dữ liệu gửi lên không hợp lệ.'),
                    'errors' => $exception->errors(),
                ], $status);
            }
        });
    })->create();

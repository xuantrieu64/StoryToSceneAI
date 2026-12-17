<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Đăng nhập bằng token Sanctum (Bearer). Hiện dùng cho khu vực quản trị;
 * có thể tái sử dụng khi nối form đăng nhập người dùng.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const TOKEN_DAYS = 7;

    public function __construct(private readonly UserPresenceService $presence)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('Bạn đã thử quá nhiều lần. Vui lòng thử lại sau :seconds giây.', ['seconds' => RateLimiter::availableIn($key)]),
            ])->status(429);
        }

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => __('Email hoặc mật khẩu không đúng.')]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => __('Tài khoản của bạn hiện không hoạt động.')])->status(403);
        }

        RateLimiter::clear($key);

        $token = $user->createToken('spa', ['*'], now()->addDays(self::TOKEN_DAYS));
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $this->presence->touch($user, true);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toAtomString(),
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        if ($user instanceof User) {
            $this->presence->clearIfNoActiveTokens($user);
        }

        return response()->json(['message' => __('Đã đăng xuất.')]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof User) {
            $this->presence->touch($user, true);
        }

        return response()->json(['online' => true]);
    }

    /** @return array{id: int, name: string, email: string, role: string, is_admin: bool} */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_admin' => $user->isAdmin(),
        ];
    }
}

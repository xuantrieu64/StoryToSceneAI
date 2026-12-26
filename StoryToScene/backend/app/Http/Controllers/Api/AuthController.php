<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthErrorCode;
use App\Services\Auth\AuthException;
use App\Services\Auth\OtpService;
use App\Services\Auth\TokenService;
use App\Services\Auth\TwoFactorService;
use App\Services\UserPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Đăng nhập bằng token Sanctum (Bearer) riêng cho khu vực quản trị.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const TOKEN_DAYS = 7;

    public function __construct(
        private readonly UserPresenceService $presence,
        private readonly OtpService $otpService,
        private readonly TokenService $tokens,
        private readonly TwoFactorService $twoFactor,
    ) {}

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

        if (! $user || ! is_string($user->password) || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => __('Email hoặc mật khẩu không đúng.')]);
        }

        RateLimiter::clear($key);

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => __('Tài khoản của bạn hiện không hoạt động.')])->status(403);
        }

        if ($user->email_verified_at === null) {
            throw ValidationException::withMessages(['email' => __('Vui lòng xác minh email trước khi đăng nhập.')])->status(403);
        }

        if (! $user->isAdmin()) {
            throw ValidationException::withMessages(['email' => __('Tài khoản này không có quyền quản trị.')])->status(403);
        }

        if ($user->hasTwoFactorEnabled()) {
            $this->otpService->send($user->email, OtpService::PURPOSE_LOGIN_2FA, (int) $user->getKey());
            $challenge = $this->tokens->issueChallenge($user, false);

            return response()->json([
                'requires_2fa' => true,
                'challenge_token' => $challenge['challenge_token'],
                'expires_at' => $challenge['expires_at'],
            ], 202);
        }

        return $this->issueAdminAccessResponse($user, $request);
    }

    public function verifyTwoFactor(Request $request): JsonResponse
    {
        $challenge = $request->user()?->currentAccessToken();
        if (! $challenge instanceof PersonalAccessToken || ! in_array('2fa-challenge', $challenge->abilities ?? [], true)) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                __('Phiên xác minh hai lớp không hợp lệ hoặc đã hết hạn.'),
                401,
            );
        }

        $data = $request->validate([
            'otp' => ['nullable', 'string', 'size:6'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        if (empty($data['otp']) && empty($data['recovery_code'])) {
            throw ValidationException::withMessages(['otp' => __('Vui lòng nhập mã xác minh hoặc mã khôi phục.')]);
        }

        $user = $this->twoFactor->verifyLogin(
            (int) $request->user()->getKey(),
            $data['otp'] ?? null,
            $data['recovery_code'] ?? null,
        );

        $challenge->delete();

        if (! $user->isActive() || $user->email_verified_at === null || ! $user->isAdmin()) {
            throw new AuthException(AuthErrorCode::SESSION_UNAUTHENTICATED, __('Tài khoản không đủ điều kiện truy cập quản trị.'), 403);
        }

        return $this->issueAdminAccessResponse($user, $request);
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

    private function issueAdminAccessResponse(User $user, Request $request): JsonResponse
    {
        $token = $user->createToken('spa', ['*'], now()->addDays(self::TOKEN_DAYS));
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $this->presence->touch($user, true);

        return response()->json([
            'requires_2fa' => false,
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toAtomString(),
            'user' => $this->userPayload($user),
        ]);
    }

    /** @return array{id: int, name: string, email: string, role: string, is_admin: bool} */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => (string) ($user->full_name ?: $user->name),
            'email' => $user->email,
            'role' => $user->role,
            'is_admin' => $user->isAdmin(),
        ];
    }
}

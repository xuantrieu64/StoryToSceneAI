<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RejectTwoFactorChallengeToken;
use App\Http\Requests\Auth\ConfirmOtpRequest;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\PasswordConfirmRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResendOtpRequest;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Http\Requests\Auth\VerifyTwoFactorRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\AuthErrorCode;
use App\Services\Auth\AuthException;
use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\TokenService;
use App\Services\Auth\TwoFactorService;
use App\Services\UserPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly GoogleAuthService $googleAuth,
        private readonly TwoFactorService $twoFactor,
        private readonly TokenService $tokens,
        private readonly UserPresenceService $presence,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $this->auth->register($request->validated());

        return response()->json([
            'message' => __('Mã xác minh đã được gửi đến email của bạn.'),
            'email' => $request->validated('email'),
        ], 202);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        $this->auth->verifyEmail(
            $request->validated('email'),
            $request->validated('otp'),
        );

        return response()->json(['message' => 'Email đã được xác minh.']);
    }

    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        $this->auth->resendOtp(
            $request->validated('email'),
        );

        return response()->json([
            'message' => __('Nếu tài khoản đang chờ xác minh, mã mới sẽ được gửi đến email.'),
        ], 202);
    }

    public function verifyTwoFactor(VerifyTwoFactorRequest $request): JsonResponse
    {
        $challenge = $this->requireChallenge($request);

        $user = $this->twoFactor->verifyLogin(
            (int) $request->user()->getKey(),
            $request->validated('otp'),
            $request->validated('recovery_code'),
        );

        $challenge->delete(); // revoke challenge token

        if ($user->isBanned()) {
            throw new AuthException(AuthErrorCode::ACCOUNT_BANNED, __('Tài khoản đã bị cấm vĩnh viễn.'), 403);
        }

        if ($user->isSuspended()) {
            throw new AuthException(AuthErrorCode::ACCOUNT_SUSPENDED, __('Tài khoản đang bị tạm khóa. Vui lòng liên hệ hỗ trợ.'), 403);
        }

        $issued = $this->tokens->issueAccess($user, $challenge->can('remember'));
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $this->presence->touch($user, true);

        return response()->json([
            'user' => new UserResource($user->load('creditWallet')),
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
        ]);
    }

    public function resendTwoFactor(Request $request): JsonResponse
    {
        $this->requireChallenge($request);
        $this->twoFactor->resendLoginOtp((int) $request->user()->getKey());

        return response()->json(['message' => __('Mã xác minh đã được gửi lại.')], 202);
    }

    public function cancelTwoFactor(Request $request): JsonResponse
    {
        $challenge = $request->user()?->currentAccessToken();
        if ($challenge !== null) {
            $challenge->delete();
        }

        return response()->json(['message' => 'Đã hủy xác minh hai lớp.']);
    }

    public function requestEnableTwoFactor(PasswordConfirmRequest $request): JsonResponse
    {
        $this->twoFactor->requestEnable($this->authenticatedUser($request), $this->password($request));

        return response()->json(['message' => __('Mã xác minh đã được gửi đến email của bạn.')], 202);
    }

    public function confirmEnableTwoFactor(ConfirmOtpRequest $request): JsonResponse
    {
        $codes = $this->twoFactor->confirmEnable(
            $this->authenticatedUser($request),
            $request->validated('otp'),
        );

        return response()->json([
            'message' => __('Đã bật xác thực hai lớp. Hãy lưu các mã khôi phục ở nơi an toàn.'),
            'recovery_codes' => $codes,
        ]);
    }

    public function requestDisableTwoFactor(PasswordConfirmRequest $request): JsonResponse
    {
        $this->twoFactor->requestDisable($this->authenticatedUser($request), $this->password($request));

        return response()->json(['message' => __('Mã xác minh đã được gửi đến email của bạn.')], 202);
    }

    public function confirmDisableTwoFactor(ConfirmOtpRequest $request): JsonResponse
    {
        $user = $this->twoFactor->confirmDisable(
            $this->authenticatedUser($request),
            $request->validated('otp'),
            $request->user()->currentAccessToken()?->id,
        );

        return response()->json([
            'message' => 'Đã tắt xác thực hai lớp.',
            'user' => new UserResource($user->load('creditWallet')),
        ]);
    }

    public function regenerateRecoveryCodes(PasswordConfirmRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $password = $this->password($request);
        $otp = $request->validated('otp');

        if (! is_string($otp)) {
            $this->twoFactor->requestRecoveryCodeRegeneration($user, $password);

            return response()->json(['message' => __('Mã xác minh đã được gửi đến email của bạn.')], 202);
        }

        return response()->json([
            'message' => __('Mã khôi phục mới đã được tạo. Hãy lưu chúng ở nơi an toàn.'),
            'recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($user, $password, $otp),
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->validated('email'),
            $request->validated('password'),
            $request,
            $request->boolean('remember'),
        );

        return $this->respondWithLogin($result);
    }

    public function googleLogin(GoogleLoginRequest $request): JsonResponse
    {
        $result = $this->googleAuth->login(
            $request->validated('credential'),
            $request->boolean('remember'),
        );

        return $this->respondWithLogin($result);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        if ($user instanceof User) {
            $this->presence->clearIfNoActiveTokens($user);
        }

        return response()->json(['message' => __('Đăng xuất thành công.')]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $this->presence->touch($user, true);

        return response()->json([
            'online' => $user->isOnline(),
            'last_seen_at' => $user->last_seen_at?->toIso8601String(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($this->authenticatedUser($request)->load('creditWallet')),
        ]);
    }

    private function respondWithLogin(array $result): JsonResponse
    {
        if ($result['requires_2fa'] ?? false) {
            return response()->json([
                'requires_2fa' => true,
                'challenge_token' => $result['challenge_token'],
                'expires_at' => $result['expires_at'],
            ], 202);
        }

        return response()->json([
            'user' => new UserResource($result['user']->load('creditWallet')),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'expires_at' => $result['expires_at'],
        ]);
    }

    private function requireChallenge(Request $request): PersonalAccessToken
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! $token->can('2fa-challenge')) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                'Phiên xác minh hai lớp không hợp lệ hoặc đã hết hạn.',
                401,
            );
        }

        return $token;
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::SESSION_UNAUTHENTICATED, 'Bạn chưa đăng nhập.', 401);
        }

        if (RejectTwoFactorChallengeToken::isChallengeToken($user->currentAccessToken())) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                __('Phiên đăng nhập đang chờ xác minh hai lớp (2FA).'),
                401,
            );
        }

        return $user;
    }

    private function password(PasswordConfirmRequest $request): ?string
    {
        $password = $request->validated('password');

        return is_string($password) ? $password : null;
    }
}

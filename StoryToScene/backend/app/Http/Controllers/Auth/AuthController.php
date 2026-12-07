<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly GoogleAuthService $googleAuth,
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $this->auth->register($request->validated());

        return response()->json([
            'message' => 'Mã xác minh đã được gửi đến email của bạn.',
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
            'message' => 'Nếu tài khoản đang chờ xác minh, mã mới sẽ được gửi đến email.',
        ], 202);
    }

    public function verifyTwoFactor(VerifyTwoFactorRequest $request): JsonResponse
    {
        $pending = $this->pendingTwoFactorChallenge($request);
        $user = $this->twoFactor->verifyLogin(
            $pending['user_id'],
            $pending['challenge_id'],
            $request->validated('otp'),
            $request->validated('recovery_code'),
        );

        return $this->completeLogin($request, $user, $pending['remember']);
    }

    public function resendTwoFactor(Request $request): JsonResponse
    {
        $pending = $this->pendingTwoFactorChallenge($request);
        $this->twoFactor->resendLoginOtp($pending['user_id']);
        $request->session()->put('auth.pending_two_factor.expires_at', time() + 300);

        return response()->json(['message' => 'Mã xác minh đã được gửi lại.'], 202);
    }

    public function cancelTwoFactor(Request $request): JsonResponse
    {
        $request->session()->forget('auth.pending_two_factor');

        return response()->json(['message' => 'Đã hủy xác minh hai lớp.']);
    }

    public function requestEnableTwoFactor(PasswordConfirmRequest $request): JsonResponse
    {
        $this->twoFactor->requestEnable($this->authenticatedUser($request), $this->password($request));

        return response()->json(['message' => 'Mã xác minh đã được gửi đến email của bạn.'], 202);
    }

    public function confirmEnableTwoFactor(ConfirmOtpRequest $request): JsonResponse
    {
        $codes = $this->twoFactor->confirmEnable(
            $this->authenticatedUser($request),
            $request->validated('otp'),
        );

        return response()->json([
            'message' => 'Đã bật xác thực hai lớp. Hãy lưu các mã khôi phục ở nơi an toàn.',
            'recovery_codes' => $codes,
        ]);
    }

    public function requestDisableTwoFactor(PasswordConfirmRequest $request): JsonResponse
    {
        $this->twoFactor->requestDisable($this->authenticatedUser($request), $this->password($request));

        return response()->json(['message' => 'Mã xác minh đã được gửi đến email của bạn.'], 202);
    }

    public function confirmDisableTwoFactor(ConfirmOtpRequest $request): JsonResponse
    {
        $user = $this->twoFactor->confirmDisable(
            $this->authenticatedUser($request),
            $request->validated('otp'),
        );
        $remember = (bool) $request->session()->get('auth.remember', false);
        $request->session()->put('auth.session_version', (int) $user->session_version);
        Auth::guard('web')->login($user, $remember);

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

            return response()->json(['message' => 'Mã xác minh đã được gửi đến email của bạn.'], 202);
        }

        return response()->json([
            'message' => 'Mã khôi phục mới đã được tạo. Hãy lưu chúng ở nơi an toàn.',
            'recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($user, $password, $otp),
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->validated('email'),
            $request->validated('password'),
            $request,
        );

        if ($result['requires_2fa'] ?? false) {
            return $this->beginTwoFactorChallenge(
                $request,
                $result['user'],
                $request->boolean('remember'),
            );
        }

        return $this->completeLogin($request, $result['user'], $request->boolean('remember'));
    }

    public function googleLogin(GoogleLoginRequest $request): JsonResponse
    {
        $result = $this->googleAuth->login($request->validated('credential'));

        if ($result['requires_2fa'] ?? false) {
            return $this->beginTwoFactorChallenge(
                $request,
                $result['user'],
                $request->boolean('remember'),
            );
        }

        return $this->completeLogin($request, $result['user'], $request->boolean('remember'));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Đăng xuất thành công.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::SESSION_UNAUTHENTICATED, 'Bạn chưa đăng nhập.', 401);
        }

        return response()->json(['user' => new UserResource($user->load('creditWallet'))]);
    }

    /**
     * @return array{user_id: int, challenge_id: string, remember: bool}
     */
    private function pendingTwoFactorChallenge(Request $request): array
    {
        $pending = $request->session()->get('auth.pending_two_factor');

        if (
            ! is_array($pending)
            || ! isset($pending['user_id'], $pending['challenge_id'], $pending['remember'], $pending['expires_at'])
            || ! is_int($pending['user_id'])
            || ! is_string($pending['challenge_id'])
            || ! is_bool($pending['remember'])
            || ! is_int($pending['expires_at'])
            || $pending['expires_at'] <= time()
        ) {
            $request->session()->forget('auth.pending_two_factor');

            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
                'Phiên xác minh hai lớp không hợp lệ hoặc đã hết hạn.',
                401,
            );
        }

        return [
            'user_id' => $pending['user_id'],
            'challenge_id' => $pending['challenge_id'],
            'remember' => $pending['remember'],
        ];
    }

    private function beginTwoFactorChallenge(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('auth.pending_two_factor', [
            'user_id' => (int) $user->getKey(),
            'challenge_id' => (string) Str::uuid(),
            'remember' => $remember,
            'expires_at' => time() + 300,
        ]);

        return response()->json(['requires_2fa' => true], 202);
    }

    private function completeLogin(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::guard('web')->login($user, $remember);
        $request->session()->put([
            'auth.remember' => $remember,
            'auth.session_version' => (int) $user->session_version,
        ]);
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        return response()->json([
            'user' => new UserResource($user->load('creditWallet')),
        ]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthException(AuthErrorCode::SESSION_UNAUTHENTICATED, 'Bạn chưa đăng nhập.', 401);
        }

        return $user;
    }

    private function password(PasswordConfirmRequest $request): ?string
    {
        $password = $request->validated('password');

        return is_string($password) ? $password : null;
    }
}
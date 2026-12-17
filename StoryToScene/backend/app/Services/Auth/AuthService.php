<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Billing\CreditWalletService;
use App\Services\UserPresenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthService
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly TokenService $tokens,
        private readonly CreditWalletService $creditWalletService,
        private readonly UserPresenceService $presence,
    ) {
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): void
    {
        $email = mb_strtolower(trim($data['email']));

        $user = DB::transaction(function () use ($data, $email): User {
            $verifiedUser = User::query()
                ->where('email', $email)
                ->whereNotNull('email_verified_at')
                ->lockForUpdate()
                ->first();

            if ($verifiedUser !== null) {
                throw new AuthException(
                    AuthErrorCode::EMAIL_ALREADY_REGISTERED,
                    __('Không thể đăng ký bằng email này.'),
                    422,
                );
            }

            $user = User::query()
                ->where('email', $email)
                ->whereNull('email_verified_at')
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'full_name' => $data['name'],
                    'email' => $email,
                    'password' => $data['password'],
                    'email_verified_at' => null,
                ])->save();
            } else {
                $user->forceFill([
                    'full_name' => $data['name'],
                    'password' => $data['password'],
                    'email_verified_at' => null,
                ])->save();
            }

            return $user;
        });

        $this->otpService->send($user->email, OtpService::PURPOSE_REGISTER, (int) $user->getKey());
    }

    public function resendOtp(string $email): void
    {
        $user = User::query()
            ->where('email', mb_strtolower(trim($email)))
            ->whereNull('email_verified_at')
            ->first();

        if ($user !== null) {
            $this->otpService->send($user->email, OtpService::PURPOSE_REGISTER, (int) $user->getKey());
        }
    }


    public function verifyEmail(string $email, string $otp): void
    {
        $email = mb_strtolower(trim($email));

        if (!$this->otpService->verify($email, OtpService::PURPOSE_REGISTER, $otp)) {
            throw new AuthException(AuthErrorCode::OTP_INVALID, __('Mã xác minh không hợp lệ hoặc đã hết hạn.'), 422);
        }

        DB::transaction(function () use ($email): void {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user === null) {
                throw new AuthException(
                    AuthErrorCode::OTP_INVALID,
                    __('Mã xác minh không hợp lệ hoặc đã hết hạn.'),
                    422,
                );
            }

            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $this->creditWalletService->grantFreeTrialCredits($user);

        });
    }

    /**
     * @return array{requires_2fa: true, user: User}|array{user: User}
     */
    public function login(string $email, string $password, Request $request, bool $remember): array
    {
        $email = mb_strtolower(trim($email));
        $loginKey = 'auth-login-fail:' . hash('sha256', $email . '|' . (string) $request->ip());

        if (RateLimiter::tooManyAttempts($loginKey, 5)) {
            throw new AuthException(
                AuthErrorCode::TOO_MANY_REQUESTS,
                __('Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.'),
                429,
            );
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->password === null || !Hash::check($password, $user->password)) {
            RateLimiter::hit($loginKey, 60);
            throw new AuthException(AuthErrorCode::INVALID_CREDENTIALS, __('Email hoặc mật khẩu không chính xác.'), 401);
        }

        RateLimiter::clear($loginKey);

        if ($user->email_verified_at === null) {
            throw new AuthException(AuthErrorCode::EMAIL_UNVERIFIED, __('Vui lòng xác minh email trước khi đăng nhập.'), 403);
        }

        if ($user->isBanned()) {
            throw new AuthException(AuthErrorCode::ACCOUNT_BANNED, __('Tài khoản đã bị cấm vĩnh viễn.'), 403);
        }

        if ($user->isSuspended()) {
            throw new AuthException(AuthErrorCode::ACCOUNT_SUSPENDED, __('Tài khoản đang bị tạm khóa. Vui lòng liên hệ hỗ trợ.'), 403);
        }

        if ($user->hasTwoFactorEnabled()) {
            $this->otpService->send($user->email, OtpService::PURPOSE_LOGIN_2FA, (int) $user->getKey());
            return ['requires_2fa' => true] + $this->tokens->issueChallenge($user, $remember);
        }

        $issued = $this->tokens->issueAccess($user, $remember);
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $this->presence->touch($user, true);

        return ['requires_2fa' => false, 'user' => $user] + $issued;
    }
}
<?php

namespace App\Services\Auth;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class TwoFactorService
{
    public function __construct(private readonly OtpService $otpService) {}

    public function verifyLogin(int $userId, ?string $otp, ?string $recoveryCode): User
    {
        $user = User::query()->find($userId);

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            throw $this->invalidTwoFactorChallenge();
        }

        $failureKey = 'auth:two-factor-login:user:'.$userId;
        if (RateLimiter::tooManyAttempts($failureKey, 5)) {
            throw new AuthException(AuthErrorCode::OTP_THROTTLED, __('Bạn đã thao tác quá nhanh. Vui lòng thử lại sau.'), 429);
        }

        $isValid = false;
        if ($otp !== null) {
            $isValid = $this->otpService->verify($user->email, OtpService::PURPOSE_LOGIN_2FA, $otp);
        } elseif ($recoveryCode !== null) {
            $isValid = $this->consumeRecoveryCode($user, $recoveryCode);
            if ($isValid) {
                Mail::to($user->email)->queue(
                    (new SecurityAlertMail(SecurityAlertMail::RECOVERY_CODE_USED))->afterCommit(),
                );
            }
        }

        if (! $isValid) {
            RateLimiter::hit($failureKey, 300);
            if (RateLimiter::tooManyAttempts($failureKey, 5)) {
                throw new AuthException(AuthErrorCode::OTP_THROTTLED, __('Bạn đã thao tác quá nhanh. Vui lòng thử lại sau.'), 429);
            }
            throw $this->invalidOtp();
        }

        RateLimiter::clear($failureKey);

        return $user;
    }

    public function resendLoginOtp(int $userId): void
    {
        $user = User::query()->find($userId);
        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            throw $this->invalidTwoFactorChallenge();
        }

        $this->otpService->send($user->email, OtpService::PURPOSE_LOGIN_2FA, (int) $user->getKey());
    }

    public function requestEnable(User $user, ?string $password): void
    {
        if ($user->hasTwoFactorEnabled()) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_ALREADY_ENABLED,
                __('Xác thực hai lớp đã được bật.'),
                409,
            );
        }

        $this->confirmRecentAuthentication($user, $password);
        $this->otpService->send($user->email, OtpService::PURPOSE_ENABLE_2FA, (int) $user->getKey());
    }

    /**
     * @return list<string>
     */
    public function confirmEnable(User $user, string $otp): array
    {
        if (! $this->otpService->verify($user->email, OtpService::PURPOSE_ENABLE_2FA, $otp)) {
            throw $this->invalidOtp();
        }

        return DB::transaction(function () use ($user): array {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($lockedUser->hasTwoFactorEnabled()) {
                throw new AuthException(
                    AuthErrorCode::TWO_FACTOR_ALREADY_ENABLED,
                    __('Xác thực hai lớp đã được bật.'),
                    409,
                );
            }

            [$plainCodes, $hashedCodes] = $this->makeRecoveryCodes();
            $lockedUser->forceFill([
                'two_factor_enabled_at' => now(),
                'two_factor_recovery_codes' => $hashedCodes,
            ])->save();

            return $plainCodes;
        });
    }

    public function requestDisable(User $user, ?string $password): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_NOT_ENABLED,
                __('Xác thực hai lớp chưa được bật.'),
                409,
            );
        }

        $this->confirmRecentAuthentication($user, $password);
        $this->otpService->send($user->email, OtpService::PURPOSE_DISABLE_2FA, (int) $user->getKey());
    }

    public function confirmDisable(User $user, string $otp, ?int $currentTokenId = null): User
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw new AuthException(AuthErrorCode::TWO_FACTOR_NOT_ENABLED, __('Xác thực hai lớp chưa được bật.'), 409);
        }

        // Xác thực OTP bên ngoài transaction để attempts++ được lưu lại khi nhập sai mã.
        if (! $this->otpService->verify($user->email, OtpService::PURPOSE_DISABLE_2FA, $otp)) {
            throw $this->invalidOtp();
        }

        $disabledUser = DB::transaction(function () use ($user, $currentTokenId): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (! $lockedUser->hasTwoFactorEnabled()) {
                throw new AuthException(AuthErrorCode::TWO_FACTOR_NOT_ENABLED, __('Xác thực hai lớp chưa được bật.'), 409);
            }

            $lockedUser->forceFill([
                'two_factor_enabled_at' => null,
                'two_factor_recovery_codes' => null,
            ])->save();

            // Revoke all other devices; keep current device logged in.
            $query = $lockedUser->tokens();
            if ($currentTokenId !== null) {
                $query->where('id', '!=', $currentTokenId);
            }
            $query->delete();

            return $lockedUser;
        });

        Mail::to($user->email)->queue(
            (new SecurityAlertMail(SecurityAlertMail::TWO_FACTOR_DISABLED))->afterCommit(),
        );

        return $disabledUser;
    }

    public function requestRecoveryCodeRegeneration(User $user, ?string $password): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_NOT_ENABLED,
                __('Xác thực hai lớp chưa được bật.'),
                409,
            );
        }

        $this->confirmRecentAuthentication($user, $password);
        $this->otpService->send(
            $user->email,
            OtpService::PURPOSE_REGENERATE_CODES,
            (int) $user->getKey(),
        );
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user, ?string $password, string $otp): array
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw new AuthException(
                AuthErrorCode::TWO_FACTOR_NOT_ENABLED,
                __('Xác thực hai lớp chưa được bật.'),
                409,
            );
        }

        $this->confirmRecentAuthentication($user, $password);
        if (! $this->otpService->verify($user->email, OtpService::PURPOSE_REGENERATE_CODES, $otp)) {
            throw $this->invalidOtp();
        }

        return DB::transaction(function () use ($user): array {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (! $lockedUser->hasTwoFactorEnabled()) {
                throw new AuthException(
                    AuthErrorCode::TWO_FACTOR_NOT_ENABLED,
                    __('Xác thực hai lớp chưa được bật.'),
                    409,
                );
            }

            [$plainCodes, $hashedCodes] = $this->makeRecoveryCodes();
            $lockedUser->forceFill(['two_factor_recovery_codes' => $hashedCodes])->save();

            return $plainCodes;
        });
    }

    private function confirmRecentAuthentication(User $user, ?string $password): void
    {
        if (is_string($user->password) && $user->password !== '') {
            if (! is_string($password) || $password === '') {
                throw new AuthException(
                    AuthErrorCode::RECENT_AUTHENTICATION_REQUIRED,
                    'Vui lòng nhập mật khẩu để xác nhận.',
                    401,
                );
            }
            if (! Hash::check($password, $user->password)) {
                throw new AuthException(
                    AuthErrorCode::INVALID_CREDENTIALS,
                    __('Mật khẩu không chính xác.'),
                    401,
                );
            }

            return;
        }
        // Google-only user (password null)
        if ($user->last_login_at === null || $user->last_login_at->lt(now()->subMinutes(10))) {
            throw new AuthException(
                AuthErrorCode::RECENT_AUTHENTICATION_REQUIRED,
                __('Vui lòng đăng nhập lại trước khi thay đổi cài đặt bảo mật.'),
                403,
            );
        }
    }

    private function consumeRecoveryCode(User $user, string $recoveryCode): bool
    {
        return DB::transaction(function () use ($user, $recoveryCode): bool {
            $lockedUser = User::query()->lockForUpdate()->find($user->getKey());
            if ($lockedUser === null || ! $lockedUser->hasTwoFactorEnabled()) {
                return false;
            }

            $hashedCodes = $lockedUser->two_factor_recovery_codes ?? [];
            foreach ($hashedCodes as $index => $hashedCode) {
                if (is_string($hashedCode) && Hash::check($recoveryCode, $hashedCode)) {
                    unset($hashedCodes[$index]);
                    $lockedUser->forceFill([
                        'two_factor_recovery_codes' => array_values($hashedCodes),
                    ])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private function makeRecoveryCodes(): array
    {
        $plainCodes = [];
        $hashedCodes = [];

        for ($index = 0; $index < 8; $index++) {
            $code = Str::lower(Str::random(4)).'-'.Str::lower(Str::random(4));
            $plainCodes[] = $code;
            $hashedCodes[] = Hash::make($code);
        }

        return [$plainCodes, $hashedCodes];
    }

    private function invalidOtp(): AuthException
    {
        return new AuthException(
            AuthErrorCode::OTP_INVALID,
            __('Mã xác minh không hợp lệ hoặc đã hết hạn.'),
            422,
        );
    }

    private function invalidTwoFactorChallenge(): AuthException
    {
        return new AuthException(
            AuthErrorCode::TWO_FACTOR_CHALLENGE_INVALID,
            'Phiên xác minh hai lớp không hợp lệ.',
            401,
        );
    }
}

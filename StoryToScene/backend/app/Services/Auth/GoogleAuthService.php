<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Billing\CreditWalletService;
use App\Services\GoogleIdentityService;
use App\Services\UserPresenceService;
use Illuminate\Support\Facades\DB;

class GoogleAuthService
{
    public function __construct(
        private readonly GoogleIdentityService $googleIdentity,
        private readonly OtpService $otpService,
        private readonly TokenService $tokens,
        private readonly CreditWalletService $creditWalletService,
        private readonly UserPresenceService $presence,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function findOrCreateUser(array $payload): User
    {
        if (
            ($payload['email_verified'] ?? null) !== true
            || ! is_string($payload['google_id'] ?? null)
            || ! is_string($payload['email'] ?? null)
            || filter_var($payload['email'], FILTER_VALIDATE_EMAIL) === false
        ) {
            throw $this->invalidCredential();
        }

        $googleId = trim($payload['google_id']);
        $email = mb_strtolower(trim($payload['email']));
        $avatarUrl = $this->avatarUrl($payload['picture'] ?? null);
        $name = $this->name($payload['name'] ?? null, $email);

        return DB::transaction(function () use ($googleId, $email, $avatarUrl, $name): User {
            $user = User::query()
                ->where('google_id', $googleId)
                ->lockForUpdate()
                ->first();

            if ($user !== null) {
                if ($user->email_verified_at === null) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                $this->ensureWallet($user);

                return $user;
            }

            if ($this->deletedUserExists('google_id', $googleId)) {
                throw $this->deletedAccount();
            }

            $user = User::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($user !== null) {
                if ($user->google_id !== null && ! hash_equals((string) $user->google_id, $googleId)) {
                    throw $this->invalidCredential();
                }

                if ($user->email_verified_at === null) {
                    $user->forceFill([
                        'password' => null,
                        'google_id' => $googleId,
                        'email_verified_at' => now(),
                        'avatar_url' => $user->avatar_url ?: $avatarUrl,
                    ])->save();
                    $this->tokens->revokeAll($user); // huỷ token cũ nếu có
                } else {
                    $user->forceFill([
                        'google_id' => $googleId,
                        'avatar_url' => $user->avatar_url ?: $avatarUrl,
                    ])->save();
                }

                $this->ensureWallet($user);

                return $user;
            }

            if ($this->deletedUserExists('email', $email)) {
                throw $this->deletedAccount();
            }

            $user = new User;
            $user->forceFill([
                'full_name' => $name,
                'email' => $email,
                'password' => null,
                'google_id' => $googleId,
                'email_verified_at' => now(),
                'avatar_url' => $avatarUrl,
            ])->save();

            $this->ensureWallet($user);

            return $user;
        });
    }

    /**
     * @return array{requires_2fa:true, challenge_token:string, expires_at:string}
     *                                                                             | array{requires_2fa:false, user:User, token:string, expires_at:string}
     */
    public function login(string $credential, bool $remember): array
    {
        $user = $this->findOrCreateUser($this->googleIdentity->verify($credential));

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
            'last_login_ip' => request()->ip(),
        ])->save();
        $this->presence->touch($user, true);

        return ['requires_2fa' => false, 'user' => $user] + $issued;
    }

    private function deletedUserExists(string $column, string $value): bool
    {
        return User::withTrashed()
            ->where($column, $value)
            ->whereNotNull('deleted_at')
            ->exists();
    }

    private function ensureWallet(User $user): void
    {
        $this->creditWalletService->grantFreeTrialCredits($user);
    }

    private function avatarUrl(mixed $picture): ?string
    {
        if (! is_string($picture) || filter_var($picture, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return mb_substr($picture, 0, 1000);
    }

    private function name(mixed $name, string $email): string
    {
        $name = is_string($name) && trim($name) !== ''
            ? trim($name)
            : (string) strstr($email, '@', true);

        return mb_substr($name, 0, 255);
    }

    private function invalidCredential(): AuthException
    {
        return new AuthException(
            AuthErrorCode::INVALID_CREDENTIALS,
            __('Thông tin đăng nhập Google không hợp lệ.'),
            401,
        );
    }

    private function deletedAccount(): AuthException
    {
        return new AuthException(
            AuthErrorCode::ACCOUNT_DELETED,
            __('Tài khoản đã bị xóa. Vui lòng liên hệ bộ phận hỗ trợ để được xem xét khôi phục.'),
            403,
        );
    }
}

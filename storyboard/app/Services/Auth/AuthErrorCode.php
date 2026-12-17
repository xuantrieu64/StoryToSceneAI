<?php

namespace App\Services\Auth;

final class AuthErrorCode
{
    public const INVALID_CREDENTIALS = 'invalid_credentials';

    public const GOOGLE_AUTH_UNAVAILABLE = 'google_auth_unavailable';

    public const EMAIL_UNVERIFIED = 'email_unverified';

    public const EMAIL_ALREADY_REGISTERED = 'email_already_registered';

    public const OTP_INVALID = 'otp_invalid';

    public const OTP_THROTTLED = 'otp_throttled';

    public const SESSION_UNAUTHENTICATED = 'session_unauthenticated';

    public const TWO_FACTOR_CHALLENGE_INVALID = 'two_factor_challenge_invalid';

    public const TWO_FACTOR_REQUIRED = 'two_factor_required';

    public const TWO_FACTOR_ALREADY_ENABLED = 'two_factor_already_enabled';

    public const TWO_FACTOR_NOT_ENABLED = 'two_factor_not_enabled';

    public const RECENT_AUTHENTICATION_REQUIRED = 'recent_authentication_required';

    public const ACCOUNT_DELETED = 'account_deleted';

    public const ACCOUNT_SUSPENDED = 'account_suspended';

    public const ACCOUNT_BANNED = 'account_banned';

    public const TOO_MANY_REQUESTS = 'too_many_requests';

    public const VALIDATION_ERROR = 'validation_error';

    public const ORIGIN_NOT_ALLOWED = 'origin_not_allowed';

    public const CSRF_HEADER_REQUIRED = 'csrf_header_required';
}

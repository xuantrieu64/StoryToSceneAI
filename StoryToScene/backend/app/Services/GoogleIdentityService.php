<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleIdentityService
{
    /**
     * @return array{google_id:string,email:string,name:string|null,picture:string|null,email_verified:bool}
     */
    public function verify(string $credential): array
    {
        if ($credential === '') {
            throw new RuntimeException('Google credential is required.');
        }

        $clientId = config('services.google.client_id');
        if (!is_string($clientId) || $clientId === '') {
            throw new RuntimeException('Google OAuth is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $credential]);
        } catch (ConnectionException) {
            throw new RuntimeException('Google authentication is temporarily unavailable.');
        }

        if (!$response->successful()) {
            throw new RuntimeException('The Google credential is invalid or has expired.');
        }

        $payload = $response->json();
        $audience = (string) ($payload['aud'] ?? '');
        $issuer = (string) ($payload['iss'] ?? '');
        $subject = (string) ($payload['sub'] ?? '');
        $email = strtolower((string) ($payload['email'] ?? ''));
        $expiresAt = (int) ($payload['exp'] ?? 0);
        $issuedAt = (int) ($payload['iat'] ?? 0);
        $emailVerified = ($payload['email_verified'] ?? false);

        if (!in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)
            || $audience !== $clientId
            || $subject === ''
            || $email === ''
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || $expiresAt <= time()
            || ($issuedAt > 0 && $issuedAt > time() + 30)
            || ($emailVerified !== true && $emailVerified !== 'true')
        ) {
            throw new RuntimeException('The Google credential could not be validated.');
        }

        return [
            'google_id' => $subject,
            'email' => $email,
            'name' => isset($payload['name']) ? (string) $payload['name'] : null,
            'picture' => isset($payload['picture']) ? (string) $payload['picture'] : null,
            'email_verified' => true,
        ];
    }
}

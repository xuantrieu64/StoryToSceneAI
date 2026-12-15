<?php

namespace Tests\Feature;

use App\Services\Auth\AuthException;
use App\Services\GoogleIdentityService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleIdentityServiceTest extends TestCase
{
    public function test_it_accepts_a_verified_google_identity_for_the_configured_client(): void
    {
        config(['services.google.client_id' => 'configured-client']);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'configured-client',
                'iss' => 'https://accounts.google.com',
                'sub' => 'google-user-id',
                'email' => 'User@example.com',
                'email_verified' => 'true',
                'exp' => time() + 300,
                'iat' => time(),
                'name' => 'Google User',
                'picture' => 'https://example.com/avatar.png',
            ]),
        ]);

        $identity = app(GoogleIdentityService::class)->verify('test-google-credential');

        $this->assertSame('google-user-id', $identity['google_id']);
        $this->assertSame('user@example.com', $identity['email']);
        $this->assertTrue($identity['email_verified']);
    }

    public function test_it_rejects_a_google_identity_for_a_different_client(): void
    {
        config(['services.google.client_id' => 'configured-client']);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'different-client',
                'iss' => 'accounts.google.com',
                'sub' => 'google-user-id',
                'email' => 'user@example.com',
                'email_verified' => true,
                'exp' => time() + 300,
                'iat' => time(),
            ]),
        ]);

        try {
            app(GoogleIdentityService::class)->verify('test-google-credential');
            $this->fail('A credential with a different audience should be rejected.');
        } catch (AuthException $exception) {
            $this->assertSame(401, $exception->statusCode);
        }
    }
}

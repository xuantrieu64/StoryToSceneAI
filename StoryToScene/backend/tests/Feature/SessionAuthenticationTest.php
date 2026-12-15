<?php

namespace Tests\Feature;

use Tests\TestCase;

class SessionAuthenticationTest extends TestCase
{
    public function test_csrf_endpoint_starts_a_browser_session(): void
    {
        $this->get('/api/v1/auth/csrf')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_projects_require_a_session_authenticated_user(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
    }
}

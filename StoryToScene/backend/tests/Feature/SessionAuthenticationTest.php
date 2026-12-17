<?php

namespace Tests\Feature;

use Tests\TestCase;

class SessionAuthenticationTest extends TestCase
{
    public function test_projects_require_an_authenticated_user(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
    }
}

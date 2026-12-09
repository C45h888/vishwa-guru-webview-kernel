<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InteractsWithNhost;
use Tests\TestCase;

/**
 * AdminLogoutTest — POST /logout clears the session and redirects home.
 *
 * Doctrine (mirrors Breeze 1.x's logout flow):
 *   - The session is invalidated AND the CSRF token is regenerated so
 *     a stolen cookie can't be replayed against a new session.
 *   - After logout the identity is anonymous, so /admin redirects to /login.
 *     The logout endpoint itself redirects to /.
 */
final class AdminLogoutTest extends TestCase
{
    use InteractsWithNhost;
    use RefreshDatabase;

    private const ADMIN_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeAuthorizer([self::ADMIN_ID]);
    }

    #[Test]
    public function test_authenticated_admin_can_logout(): void
    {
        $this->actingAsNhost(self::ADMIN_ID);

        $response = $this->post('/logout');

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    #[Test]
    public function test_after_logout_admin_dashboard_redirects_to_login(): void
    {
        $this->actingAsNhost(self::ADMIN_ID);

        $this->post('/logout');

        $response = $this->get('/admin');
        $response->assertRedirect('/login');
    }
}

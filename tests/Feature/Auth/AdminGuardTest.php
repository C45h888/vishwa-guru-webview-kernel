<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InteractsWithNhost;
use Tests\TestCase;

/**
 * AdminGuardTest — the EnsureUserIsAdmin middleware gate on /admin.
 *
 * Doctrine:
 *   - `/admin` is gated by THREE middleware: web, auth, admin.
 *   - `auth` redirects unauthenticated visitors to /login.
 *   - `admin` (EnsureUserIsAdmin) returns 403 to an authenticated identity
 *     without an active project membership. The two concerns are deliberately
 *     split so a signed-in non-admin sees 403, not the login redirect.
 *   - Authorisation is read live, so revoking a membership denies the very
 *     next request without a re-login.
 */
final class AdminGuardTest extends TestCase
{
    use InteractsWithNhost;
    use RefreshDatabase;

    private const ADMIN_ID = '11111111-1111-4111-8111-111111111111';

    private const NON_ADMIN_ID = '22222222-2222-4222-8222-222222222222';

    #[Test]
    public function test_unauthenticated_admin_dashboard_redirects_to_login(): void
    {
        $response = $this->get('/admin');

        $response->assertRedirect('/login');
    }

    #[Test]
    public function test_admin_user_can_reach_admin_dashboard(): void
    {
        $this->fakeAuthorizer([self::ADMIN_ID]);
        $this->actingAsNhost(self::ADMIN_ID);

        $response = $this->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('admin/Dashboard'));
    }

    #[Test]
    public function test_non_admin_user_gets_403_on_admin_dashboard(): void
    {
        $this->fakeAuthorizer([self::ADMIN_ID]);
        $this->actingAsNhost(self::NON_ADMIN_ID);

        $response = $this->get('/admin');

        $response->assertForbidden();
    }

    #[Test]
    public function test_revoking_membership_denies_the_next_request(): void
    {
        // The whole point of deriving authorisation live: no re-login needed.
        $this->fakeAuthorizer([self::ADMIN_ID]);
        $this->actingAsNhost(self::ADMIN_ID);

        $this->get('/admin')->assertOk();

        // Registry now grants nothing. The authorizer is bound transiently, so
        // the very next request resolves the new binding — no re-login needed.
        $this->fakeAuthorizer([]);

        $this->get('/admin')->assertForbidden();
    }

    #[Test]
    public function test_recovery_identity_is_denied_once_break_glass_is_off(): void
    {
        config(['auth.break_glass' => true]);
        $this->fakeAuthorizer([]);

        $guard = $this->app->make('auth')->guard('web');
        $guard->login(\App\Auth\Nhost\NhostUser::recovery('jti-abc', 'op@localhost'));

        $this->get('/admin')->assertOk();

        config(['auth.break_glass' => false]);

        $this->get('/admin')->assertForbidden();
    }
}

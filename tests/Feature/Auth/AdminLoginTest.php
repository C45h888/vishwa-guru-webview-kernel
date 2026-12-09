<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InteractsWithNhost;
use Tests\TestCase;

/**
 * AdminLoginTest — the admin login flow against Nhost Auth.
 *
 * Doctrine:
 *   - Identity is owned by Nhost Auth. There is no local password, so these
 *     tests assert on the Auth interaction, not on a users table.
 *   - The auth surface is login + logout only. Register, forgot-password,
 *     reset-password and email-verification are INTENTIONALLY absent — see
 *     routes/auth.php.
 *   - All assertions go through the HTTP kernel.
 */
final class AdminLoginTest extends TestCase
{
    use InteractsWithNhost;
    use RefreshDatabase;

    private const TEST_EMAIL = 'admin@vishwaguru.test';

    private const TEST_PASSWORD = 'secret-password';

    private const TEST_USER_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeAuthorizer([self::TEST_USER_ID]);
    }

    #[Test]
    public function test_login_page_renders(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    #[Test]
    public function test_valid_credentials_login_and_redirect_to_admin(): void
    {
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticated();
    }

    #[Test]
    public function test_invalid_password_returns_validation_error(): void
    {
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_unknown_email_returns_same_generic_error(): void
    {
        // Doctrine: do NOT leak whether an email exists. Unknown email and bad
        // password surface the same message, so the form is not an
        // account-enumeration oracle.
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        $response = $this->post('/login', [
            'email' => 'nobody@example.test',
            'password' => 'irrelevant',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_identity_without_admin_membership_is_rejected(): void
    {
        // Auth accepts the password, but the registry grants no membership —
        // the login must still fail, with the same generic message.
        $this->fakeAuthorizer([]);
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_unverified_email_is_rejected(): void
    {
        $this->fakeNhostSignIn(
            self::TEST_EMAIL,
            self::TEST_PASSWORD,
            self::TEST_USER_ID,
            emailVerified: false,
        );

        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_unreachable_auth_service_fails_the_login(): void
    {
        // An outage must NOT silently fall back to another credential path.
        $this->fakeNhostUnavailable();

        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_throttled_after_five_failed_attempts(): void
    {
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => self::TEST_EMAIL,
                'password' => 'wrong',
            ]);
        }

        // Sixth attempt — even with the correct password — is locked.
        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function test_login_redirects_already_authenticated_admin_to_dashboard(): void
    {
        $this->actingAsNhost(self::TEST_USER_ID, self::TEST_EMAIL);

        $response = $this->get('/login');

        $response->assertRedirect('/admin');
    }

    #[Test]
    public function test_recovery_token_is_ignored_when_break_glass_is_off(): void
    {
        config(['auth.break_glass' => false]);
        $this->fakeNhostSignIn(self::TEST_EMAIL, self::TEST_PASSWORD, self::TEST_USER_ID);

        $response = $this->post('/login', [
            'recovery_token' => 'anything-at-all',
        ]);

        $response->assertSessionHasErrors('recovery_token');
        $this->assertGuest();
    }

    #[Test]
    public function test_recovery_token_is_single_use(): void
    {
        config(['auth.break_glass' => true]);

        $token = $this->app->make(\App\Auth\Recovery\RecoveryTokenService::class)
            ->issue('test');

        $first = $this->post('/login', ['recovery_token' => $token]);
        $first->assertRedirect('/admin');

        $this->post('/logout');

        $second = $this->post('/login', ['recovery_token' => $token]);
        $second->assertSessionHasErrors('recovery_token');
        $this->assertGuest();
    }

    #[Test]
    public function test_no_auth_http_call_is_made_for_an_anonymous_page(): void
    {
        Http::fake();

        $this->get('/')->assertOk();

        Http::assertNothingSent();
    }
}

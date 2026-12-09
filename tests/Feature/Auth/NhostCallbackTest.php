<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NhostCallbackTest extends TestCase
{
    #[Test]
    public function email_verification_return_renders_the_callback_stub(): void
    {
        $response = $this->get('/auth/callback?flow=email-verification');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertInertia(fn ($page) => $page
                ->component('Auth/NhostCallback')
                ->where('flow', 'email-verification')
            );
    }

    #[Test]
    public function password_reset_return_renders_the_callback_stub(): void
    {
        $response = $this->get('/auth/callback?flow=password-reset');

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/NhostCallback')
                ->where('flow', 'password-reset')
            );
    }

    #[Test]
    public function sensitive_and_unrecognized_query_values_are_removed_before_rendering(): void
    {
        $response = $this->get('/auth/callback?flow=email-verification&ticket=do-not-render&code=also-private');

        $response->assertStatus(303)
            ->assertRedirect(route('auth.nhost.callback', ['flow' => 'email-verification']))
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee('do-not-render')
            ->assertDontSee('also-private');
    }

    #[Test]
    public function invalid_flow_labels_are_removed_and_do_not_become_page_content(): void
    {
        $response = $this->get('/auth/callback?flow=%3Cscript%3Ealert(1)%3C%2Fscript%3E');

        $response->assertStatus(303)
            ->assertRedirect(route('auth.nhost.callback'))
            ->assertDontSee('<script>');
    }

    #[Test]
    public function callback_without_flow_renders_a_neutral_state(): void
    {
        $response = $this->get('/auth/callback');

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/NhostCallback')
                ->where('flow', 'unknown')
            );
    }
}

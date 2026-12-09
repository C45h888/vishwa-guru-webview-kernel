<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for temple:auth:recovery-token.
 *
 * Doctrine: break-glass is off by default. Minting requires the explicit
 * opt-in flag; nothing in the default configuration can produce a token.
 */
final class RecoveryTokenCommandTest extends TestCase
{
    #[Test]
    public function refuses_to_mint_when_break_glass_is_off(): void
    {
        config(['auth.break_glass' => false]);

        $this->artisan('temple:auth:recovery-token')
            ->assertFailed();
    }

    #[Test]
    public function mints_a_token_when_break_glass_is_on(): void
    {
        config(['auth.break_glass' => true]);

        $this->artisan('temple:auth:recovery-token', ['--reason' => 'drill'])
            ->assertSuccessful();
    }
}

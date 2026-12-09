<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Nhost;

use App\Auth\Nhost\NhostIdentity;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NhostIdentity — built only from payloads Nhost Auth
 * actually returned.
 *
 * @covers \App\Auth\Nhost\NhostIdentity
 */
final class NhostIdentityTest extends TestCase
{
    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'e48a484b-266b-456d-acc9-a8e8341c4a2c',
            'email' => 'admin@vishwaguru.local',
            'displayName' => 'Temple Trust Admin',
            'emailVerified' => true,
            'roles' => ['user', 'me'],
        ], $overrides);
    }

    #[Test]
    public function accepts_a_complete_payload(): void
    {
        $identity = NhostIdentity::fromAuthPayload($this->payload());

        $this->assertSame('e48a484b-266b-456d-acc9-a8e8341c4a2c', $identity->userId);
        $this->assertSame('admin@vishwaguru.local', $identity->email);
        $this->assertSame('Temple Trust Admin', $identity->displayName);
        $this->assertTrue($identity->emailVerified);
        $this->assertSame(['user', 'me'], $identity->roles);
    }

    #[Test]
    public function falls_back_to_email_when_display_name_is_missing(): void
    {
        $identity = NhostIdentity::fromAuthPayload($this->payload(['displayName' => null]));

        $this->assertSame('admin@vishwaguru.local', $identity->displayName);
    }

    #[Test]
    public function drops_non_string_roles(): void
    {
        $identity = NhostIdentity::fromAuthPayload($this->payload(['roles' => ['user', 42, null]]));

        $this->assertSame(['user'], $identity->roles);
    }

    #[Test]
    public function defaults_to_no_roles_when_absent(): void
    {
        $identity = NhostIdentity::fromAuthPayload($this->payload(['roles' => null]));

        $this->assertSame([], $identity->roles);
    }

    #[Test]
    public function rejects_a_payload_without_an_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        NhostIdentity::fromAuthPayload($this->payload(['id' => null]));
    }

    #[Test]
    public function rejects_a_payload_without_an_email(): void
    {
        $this->expectException(InvalidArgumentException::class);
        NhostIdentity::fromAuthPayload($this->payload(['email' => '']));
    }
}

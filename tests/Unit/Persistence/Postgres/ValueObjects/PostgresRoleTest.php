<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence\Postgres\ValueObjects;

use App\Persistence\Postgres\ValueObjects\PostgresRole;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for PostgresRole enum.
 */
final class PostgresRoleTest extends TestCase
{
    #[Test]
    public function it_has_exactly_three_roles(): void
    {
        $this->assertCount(3, PostgresRole::cases());
    }

    #[Test]
    public function the_expected_roles_are_present(): void
    {
        $values = array_map(fn ($r) => $r->value, PostgresRole::cases());
        sort($values);

        $this->assertSame(['app', 'migrate', 'reader'], $values);
    }

    #[Test]
    public function migrate_requires_ddl(): void
    {
        $this->assertTrue(PostgresRole::Migrate->requiresDdl());
    }

    #[Test]
    public function app_does_not_require_ddl(): void
    {
        $this->assertFalse(PostgresRole::App->requiresDdl());
    }

    #[Test]
    public function reader_does_not_require_ddl(): void
    {
        $this->assertFalse(PostgresRole::Reader->requiresDdl());
    }

    #[Test]
    public function label_includes_descriptive_suffix(): void
    {
        $this->assertStringContainsString('DDL', PostgresRole::Migrate->label());
        $this->assertStringContainsString('read-write', PostgresRole::App->label());
        $this->assertStringContainsString('read-only', PostgresRole::Reader->label());
    }

    #[Test]
    public function tryFrom_parses_known_role_strings(): void
    {
        $this->assertSame(PostgresRole::Migrate, PostgresRole::tryFrom('migrate'));
        $this->assertSame(PostgresRole::App, PostgresRole::tryFrom('app'));
        $this->assertSame(PostgresRole::Reader, PostgresRole::tryFrom('reader'));
    }

    #[Test]
    public function tryFrom_returns_null_for_unknown_values(): void
    {
        $this->assertNull(PostgresRole::tryFrom('admin'));
        $this->assertNull(PostgresRole::tryFrom('owner')); // retired with the Neon role tier
        $this->assertNull(PostgresRole::tryFrom(''));
    }
}

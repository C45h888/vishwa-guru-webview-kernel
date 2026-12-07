<?php

declare(strict_types=1);

namespace Tests\Feature\Persistence\Postgres;

use App\Persistence\Postgres\Diagnostics\PostgresDiagnosticsProbe;
use App\Persistence\Postgres\ValueObjects\PostgresConnectionConfig;
use App\Runtime\Diagnostics\HealthCheckAggregator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests verifying end-to-end integration of the Postgres module
 * with the existing Laravel container, runtime health subsystem, and
 * config/database.php.
 */
final class IntegrationTest extends TestCase
{
    #[Test]
    public function the_pgsql_connection_block_resolves_via_config_database_php(): void
    {
        $connections = config('database.connections');

        $this->assertArrayHasKey('pgsql', $connections);
        $this->assertSame('pgsql', $connections['pgsql']['driver']);
        $this->assertSame('temple-trust', $connections['pgsql']['application_name']);
    }

    /**
     * The `neon` alias block is gone. DB_CONNECTION must resolve to a real
     * connection, and the Neon-branded defaults must not come back.
     */
    #[Test]
    public function the_neon_connection_alias_is_gone(): void
    {
        $connections = config('database.connections');

        $this->assertArrayNotHasKey('neon', $connections);
        $this->assertArrayNotHasKey('neon', config('services'));
    }

    #[Test]
    public function the_database_role_key_is_configured(): void
    {
        $this->assertSame('app', config('database.role'));
    }

    #[Test]
    public function the_postgres_diagnostics_probe_is_tagged_for_the_health_aggregator(): void
    {
        $aggregator = $this->app->make(HealthCheckAggregator::class);

        $results = $aggregator->probe();

        $this->assertArrayHasKey('postgres', $results);
        $this->assertArrayHasKey('database', $results);
        $this->assertArrayHasKey('cache', $results);
        $this->assertArrayHasKey('queue', $results);
    }

    #[Test]
    public function the_postgres_connection_config_resolves_from_the_container(): void
    {
        $config = $this->app->make(PostgresConnectionConfig::class);
        $this->assertInstanceOf(PostgresConnectionConfig::class, $config);
    }

    #[Test]
    public function the_postgres_diagnostics_probe_resolves_from_the_container(): void
    {
        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $this->assertInstanceOf(PostgresDiagnosticsProbe::class, $probe);
    }

    /**
     * The testing DB is SQLite, so the probe must take its driver-conditional
     * short-circuit and report OK with an explicit "skipped" — not fail on
     * missing pgcrypto/citext.
     */
    #[Test]
    public function the_probe_completes_on_the_sqlite_testing_connection(): void
    {
        $probe = $this->app->make(PostgresDiagnosticsProbe::class);

        $result = $probe->probe();

        $this->assertNotNull($result);
        $this->assertSame('postgres', $result->name);
        $this->assertGreaterThanOrEqual(0.0, $result->latencyMs);
        $this->assertTrue($result->isHealthy());
        $this->assertStringContainsString('skipped', $result->detail ?? '');
    }
}

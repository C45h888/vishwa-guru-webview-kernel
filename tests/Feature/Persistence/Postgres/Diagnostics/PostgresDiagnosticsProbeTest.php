<?php

declare(strict_types=1);

namespace Tests\Feature\Persistence\Postgres\Diagnostics;

use App\Persistence\Contracts\PersistenceAdapterContract;
use App\Persistence\Postgres\Diagnostics\PostgresDiagnosticsProbe;
use App\Persistence\Postgres\ValueObjects\PostgresConnectionConfig;
use App\Runtime\Diagnostics\HealthCheckResult;
use App\Shared\Support\Result;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for PostgresDiagnosticsProbe.
 *
 * Strategy: mock the PersistenceAdapterContract to control what the probe
 * sees. A real PostgreSQL server is unreachable in CI; mocking is the only
 * way to exercise the probe's full lifecycle.
 */
final class PostgresDiagnosticsProbeTest extends TestCase
{
    /**
     * Build a fake PersistenceAdapterContract whose query() returns the
     * given responses in order. Each entry is [ok, rows-or-error].
     *
     * @param  array<int, array{0: bool, 1: array<int, array<string, mixed>>|string}>  $queryResponses
     */
    private function bindFakeAdapter(array $queryResponses, string $driver = 'pgsql'): PersistenceAdapterContract
    {
        $callIndex = 0;
        $adapter = new class($queryResponses, $callIndex, $driver) implements PersistenceAdapterContract {
            /** @var array<int, array{0: bool, 1: array<int, array<string, mixed>>|string}> */
            private array $responses;

            private int $callIndex;

            private string $driverName;

            public function __construct(array $responses, int &$callIndex, string $driverName)
            {
                $this->responses = $responses;
                $this->callIndex = &$callIndex;
                $this->driverName = $driverName;
            }

            public function connect(): Result { return Result::success(null); }
            public function disconnect(): Result { return Result::success(null); }
            public function isConnected(): bool { return true; }
            public function transaction(callable $callback): Result { return Result::success(null); }
            public function driver(): string { return $this->driverName; }
            public function identifier(): \App\Shared\ValueObjects\Identifier { return \App\Shared\ValueObjects\Identifier::generate(); }

            public function query(string $sql, array $params = []): Result
            {
                if ($this->callIndex >= count($this->responses)) {
                    return Result::failure('no more mock responses');
                }
                $response = $this->responses[$this->callIndex++];
                if ($response[0]) {
                    return Result::success($response[1]);
                }

                return Result::failure((string) $response[1]);
            }

            public function execute(string $sql, array $params = []): Result
            {
                return Result::success(0);
            }

            public function connectionMetadata(): Result
            {
                return Result::success([
                    'driver' => $this->driverName,
                    'identifier' => 'fake',
                    'is_connected' => true,
                    'database' => 'appdb',
                    'host' => 'postgres',
                    'port' => 5432,
                    'username' => 'laravel_app',
                    'application_name' => 'temple-trust',
                    'sslmode' => null,
                ]);
            }
        };

        $this->app->instance(PersistenceAdapterContract::class, $adapter);
        $this->app->forgetInstance(PostgresDiagnosticsProbe::class);

        return $adapter;
    }

    #[Test]
    public function probe_name_is_postgres(): void
    {
        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $this->assertSame('postgres', $probe->name());
    }

    #[Test]
    public function probe_resolves_from_the_container(): void
    {
        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $this->assertInstanceOf(PostgresDiagnosticsProbe::class, $probe);
    }

    /**
     * The suite runs on in-memory SQLite, where pg_extension, current_user
     * and SHOW server_version do not exist. The probe must report OK with an
     * explicit "skipped" rather than fail every test that touches /health.
     */
    #[Test]
    public function probe_is_a_no_op_on_a_non_postgres_driver(): void
    {
        $this->bindFakeAdapter([], 'sqlite');

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertTrue($result->isHealthy());
        $this->assertSame('postgres', $result->name);
        $this->assertStringContainsString('skipped', $result->detail ?? '');
    }

    #[Test]
    public function probe_returns_fail_when_reachability_check_fails(): void
    {
        $this->bindFakeAdapter([
            [false, 'connection refused'],
        ]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertInstanceOf(HealthCheckResult::class, $result);
        $this->assertFalse($result->isHealthy());
        $this->assertSame('postgres', $result->name);
        $this->assertStringContainsString('reachability', $result->detail ?? '');
        $this->assertStringContainsString('connection refused', $result->detail ?? '');
    }

    /**
     * The substrate is reached over the Docker bridge as `postgres:5432`,
     * which is a local transport — TLS must NOT be demanded there.
     */
    #[Test]
    public function probe_does_not_require_tls_for_a_local_transport(): void
    {
        config(['database.connections.pgsql.host' => 'postgres']);
        $this->app->forgetInstance(PostgresConnectionConfig::class);

        $this->bindFakeAdapter([
            [true, [['one' => 1]]],
            [true, [['role_name' => 'laravel_app']]],
            [true, [['extname' => 'pgcrypto'], ['extname' => 'citext']]],
            [true, [['server_version' => '16.15']]],
        ]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertTrue($result->isHealthy());
        $this->assertStringContainsString('tls_required=no', $result->detail ?? '');
    }

    #[Test]
    public function probe_fails_a_remote_host_without_secure_sslmode(): void
    {
        config([
            'database.connections.pgsql.host' => 'db.example.com',
            'database.connections.pgsql.sslmode' => 'prefer',
        ]);
        $this->app->forgetInstance(PostgresConnectionConfig::class);

        $this->bindFakeAdapter([]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertFalse($result->isHealthy());
        $this->assertStringContainsString('sslmode', $result->detail ?? '');
        $this->assertStringContainsString('db.example.com', $result->detail ?? '');
    }

    #[Test]
    public function probe_returns_fail_when_a_required_extension_is_missing(): void
    {
        $this->bindFakeAdapter([
            [true, [['one' => 1]]],
            [true, [['role_name' => 'laravel_app']]],
            [true, [['extname' => 'pgcrypto']]], // citext missing
        ]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertFalse($result->isHealthy());
        $this->assertStringContainsString('citext', $result->detail ?? '');
    }

    /**
     * btree_gist is deliberately NOT required — the single-homepage EXCLUDE
     * constraint uses the btree access method explicitly.
     */
    #[Test]
    public function probe_does_not_require_btree_gist(): void
    {
        $this->bindFakeAdapter([
            [true, [['one' => 1]]],
            [true, [['role_name' => 'laravel_app']]],
            [true, [['extname' => 'pgcrypto'], ['extname' => 'citext']]],
            [true, [['server_version' => '16.15']]],
        ]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertTrue($result->isHealthy());
        $this->assertStringNotContainsString('btree_gist', $result->detail ?? '');
    }

    #[Test]
    public function probe_returns_ok_when_all_checks_pass(): void
    {
        $this->bindFakeAdapter([
            [true, [['one' => 1]]],
            [true, [['role_name' => 'laravel_app']]],
            [true, [['extname' => 'pgcrypto'], ['extname' => 'citext']]],
            [true, [['server_version' => '16.15']]],
        ]);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertTrue($result->isHealthy());
        $this->assertSame('postgres', $result->name);
        $this->assertGreaterThanOrEqual(0.0, $result->latencyMs);
        $this->assertStringContainsString('role=laravel_app', $result->detail ?? '');
        $this->assertStringContainsString('version=16.15', $result->detail ?? '');
    }

    #[Test]
    public function probe_never_throws_even_when_adapter_throws(): void
    {
        $throwingAdapter = new class implements PersistenceAdapterContract {
            public function connect(): Result { return Result::success(null); }
            public function disconnect(): Result { return Result::success(null); }
            public function isConnected(): bool { return true; }
            public function transaction(callable $callback): Result { return Result::success(null); }
            public function driver(): string { return 'pgsql'; }
            public function identifier(): \App\Shared\ValueObjects\Identifier { return \App\Shared\ValueObjects\Identifier::generate(); }

            public function query(string $sql, array $params = []): Result
            {
                throw new \RuntimeException('boom');
            }

            public function execute(string $sql, array $params = []): Result
            {
                return Result::success(0);
            }

            public function connectionMetadata(): Result
            {
                return Result::success([
                    'driver' => 'pgsql',
                    'identifier' => 'fake',
                    'is_connected' => true,
                    'database' => 'appdb',
                    'host' => 'postgres',
                    'port' => 5432,
                    'username' => 'laravel_app',
                    'application_name' => 'temple-trust',
                    'sslmode' => null,
                ]);
            }
        };

        $this->app->instance(PersistenceAdapterContract::class, $throwingAdapter);
        $this->app->forgetInstance(PostgresDiagnosticsProbe::class);

        $probe = $this->app->make(PostgresDiagnosticsProbe::class);
        $result = $probe->probe();

        $this->assertFalse($result->isHealthy());
        $this->assertStringContainsString('boom', $result->detail ?? '');
    }
}

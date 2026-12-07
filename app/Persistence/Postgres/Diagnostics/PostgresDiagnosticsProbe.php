<?php

declare(strict_types=1);

namespace App\Persistence\Postgres\Diagnostics;

use App\Persistence\Contracts\PersistenceAdapterContract;
use App\Persistence\Postgres\ValueObjects\PostgresConnectionConfig;
use App\Runtime\Diagnostics\HealthCheckResult;
use App\Runtime\Diagnostics\HealthProbe;
use App\Shared\Support\Result;
use Throwable;

/**
 * PostgreSQL health probe — supplements the generic DatabaseHealthProbe
 * (which only runs `SELECT 1`) with Postgres-specific checks:
 *
 *   0. TLS posture, but ONLY when the server is remote (see below)
 *   1. Reachability (SELECT 1) — proves the connection round-trips
 *   2. Current role (SELECT current_user) — informational
 *   3. Required extensions present (pgcrypto, citext)
 *   4. Server version (SHOW server_version)
 *
 * ## Driver-conditional
 *
 * This probe is a no-op on any non-Postgres connection. The test suite runs
 * on in-memory SQLite, where `pg_extension`, `current_user` and
 * `SHOW server_version` do not exist — running these checks there would
 * fail every test that touches /health. On a non-pgsql driver the probe
 * reports OK with a `skipped` detail rather than pretending to have checked
 * anything.
 *
 * ## TLS is enforced only for a remote server
 *
 * The self-hosted substrate is reached over the Docker bridge as
 * `postgres:5432`. Traffic never leaves the host, and the server does not
 * offer TLS there — so demanding `sslmode >= require` would make /health
 * permanently red for a perfectly healthy connection.
 *
 * `PostgresConnectionConfig::requiresTls()` therefore returns true only for
 * a host that is NOT loopback, NOT a single-label container service name,
 * and NOT an RFC1918 private address. For those remote hosts the probe
 * fails when sslmode is below `require`.
 *
 * Note the deliberate absence of a `SHOW ssl` check. On a pooled
 * connection the client terminates TLS at the pooler, so Postgres reports
 * `ssl=off` for the pooler's own backend hop and `SHOW ssl` is a false
 * negative. The configured sslmode is the honest signal.
 *
 * ## Extensions
 *
 * `btree_gist` is intentionally NOT required. The single-homepage EXCLUDE
 * constraint uses the btree access method explicitly, so the schema needs
 * no extension that a managed host might refuse to install.
 *
 * Doctrine: never throws. Catches Throwable, returns HealthCheckResult::fail().
 *
 * Performance: 4 small queries total. The aggregator runs this on every
 * /health hit; load-balancer-safe.
 *
 * Output aggregation: a single failure short-circuits — if reachability
 * fails, we don't probe further.
 */
final class PostgresDiagnosticsProbe implements HealthProbe
{
    /**
     * Extensions the canonical schema installs and the application relies on.
     *
     * @var list<string>
     */
    private const REQUIRED_EXTENSIONS = ['pgcrypto', 'citext'];

    public function __construct(
        private readonly PersistenceAdapterContract $persistence,
        private readonly PostgresConnectionConfig $config,
    ) {}

    public function name(): string
    {
        return 'postgres';
    }

    public function probe(): HealthCheckResult
    {
        $start = microtime(true);

        try {
            // Non-Postgres connection: nothing here applies. Report OK with an
            // explicit "skipped" so operators never read this as a real check.
            if ($this->persistence->driver() !== 'pgsql') {
                return HealthCheckResult::ok(
                    'postgres',
                    (microtime(true) - $start) * 1000.0,
                    'skipped — driver is '.$this->persistence->driver().', not pgsql',
                );
            }

            // Check 0 — TLS posture, only when the server is remote.
            if ($this->config->requiresTls() && ! $this->config->hasSecureSslMode()) {
                return $this->fail(
                    $start,
                    sprintf(
                        'configured sslmode=%s on remote host %s — a remote PostgreSQL '
                        .'connection requires sslmode=require (or stricter: verify-ca / '
                        .'verify-full).',
                        $this->config->sslmode ?? '(unset)',
                        $this->config->host ?? '(unknown)',
                    ),
                );
            }

            // Check 1 — reachability. Proves we can round-trip a query.
            $reachability = $this->persistence->query('SELECT 1 AS one');
            if ($reachability->isFailure()) {
                return $this->fail($start, 'reachability: '.($reachability->error() ?? 'unknown'));
            }

            // Check 2 — current role (informational only). The runtime should
            // connect as the app role, not the migrate role. We don't fail for
            // the DDL role (some operators intentionally use it) — we surface
            // it for ops review.
            $role = $this->persistence->query('SELECT current_user AS role_name');
            $currentRole = $role->isOk() ? (string) $this->firstRowValue($role, 'role_name') : 'unknown';

            // Check 3 — required extensions.
            $extensionsResult = $this->persistence->query(
                "SELECT extname FROM pg_extension WHERE extname IN ('pgcrypto','citext')",
            );
            if ($extensionsResult->isFailure()) {
                return $this->fail($start, 'extensions check failed: '.($extensionsResult->error() ?? 'unknown'));
            }

            $present = array_map(
                static fn ($row) => $row['extname'] ?? null,
                $extensionsResult->value() ?? [],
            );
            $present = array_filter($present, static fn ($v) => $v !== null);

            $missing = array_values(array_diff(self::REQUIRED_EXTENSIONS, $present));
            if ($missing !== []) {
                return $this->fail(
                    $start,
                    'missing extensions: '.implode(', ', $missing)
                        .' — database/schema/V1-schema.sql installs these via CREATE EXTENSION',
                );
            }

            // Check 4 — server version (informational).
            $versionResult = $this->persistence->query('SHOW server_version');
            $version = $versionResult->isOk()
                ? (string) $this->firstRowValue($versionResult, 'server_version')
                : 'unknown';

            $latencyMs = (microtime(true) - $start) * 1000.0;

            $detail = sprintf(
                'role=%s version=%s sslmode=%s tls_required=%s ext=[%s] db=%s via_pooler=%s',
                $currentRole,
                $version,
                $this->config->sslmode ?? 'unset',
                $this->config->requiresTls() ? 'yes' : 'no',
                implode(',', $present),
                $this->config->database ?? 'unset',
                $this->config->isPooled ? 'yes' : 'no',
            );

            return HealthCheckResult::ok('postgres', $latencyMs, $detail);
        } catch (Throwable $e) {
            return $this->fail($start, 'probe threw: '.$e->getMessage());
        }
    }

    /**
     * @param  Result<array<int, array<string, mixed>>>  $result
     */
    private function firstRowValue(Result $result, string $key): mixed
    {
        $rows = $result->value();
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        return $rows[0][$key] ?? null;
    }

    private function fail(float $start, string $detail): HealthCheckResult
    {
        $latencyMs = (microtime(true) - $start) * 1000.0;

        return HealthCheckResult::fail('postgres', $latencyMs, $detail);
    }
}

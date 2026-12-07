<?php

declare(strict_types=1);

namespace App\Persistence\Postgres\ValueObjects;

use App\Shared\Contracts\ConfigurationContract;

/**
 * Immutable snapshot of the parsed PostgreSQL connection — what
 * `temple:postgres:ping` shows and what `PostgresDiagnosticsProbe` introspects.
 *
 * Doctrine: the password is **NEVER** included in this value object.
 * Operators run `temple:postgres:ping` to see connection metadata; showing
 * the password in any command output or log line is a doctrine violation.
 * Tests verify this explicitly.
 *
 * Parses `DATABASE_URL` via PHP's built-in `parse_url()` — NOT Laravel's
 * URL parser — so the parsing is deterministic and free of framework
 * quirks. Missing fields are stored as `null` and rendered as "(not set)"
 * in CLI output so operators can spot configuration gaps.
 */
final class PostgresConnectionConfig
{
    private function __construct(
        public readonly ?string $host,
        public readonly ?string $database,
        public readonly ?string $username,
        public readonly ?string $sslmode,
        public readonly ?string $channelBinding,
        public readonly ?string $applicationName,
        public readonly PostgresRole $role,
        public readonly bool $isPooled,
    ) {}

    /**
     * Build a config from the application's ConfigurationContract.
     *
     * Reads DATABASE_URL via the `database.connections.pgsql.url` key.
     * Laravel auto-populates this key by parsing DATABASE_URL when the
     * env var is set.
     *
     * Falls back to discrete DB_HOST / DB_DATABASE / DB_USERNAME env keys
     * when DATABASE_URL is absent — which is the shape the self-hosted
     * substrate connection uses.
     *
     * Role is read from the DB_ROLE env key (migrate=DDL only, app=runtime).
     * This value object does NOT prevent DDL on the app role — that is
     * enforced by the role grant model in the database, not in code.
     */
    public static function fromConfig(ConfigurationContract $config): self
    {
        $databaseUrl = $config->get('database.connections.pgsql.url');

        $parsed = is_string($databaseUrl) ? parse_url($databaseUrl) : null;

        $host = is_array($parsed) ? ($parsed['host'] ?? null) : null;
        $database = is_array($parsed) ? ltrim($parsed['path'] ?? '', '/') ?: null : null;
        $username = is_array($parsed) ? ($parsed['user'] ?? null) : null;

        // Parse query-string flags (sslmode, channel_binding).
        $sslmode = null;
        $channelBinding = null;
        $isPooled = false;
        if (is_array($parsed) && isset($parsed['query'])) {
            parse_str($parsed['query'], $queryFlags);
            $sslmode = isset($queryFlags['sslmode']) ? (string) $queryFlags['sslmode'] : null;
            $channelBinding = isset($queryFlags['channel_binding'])
                ? (string) $queryFlags['channel_binding']
                : null;
            $isPooled = isset($queryFlags['pgbouncer']) && $queryFlags['pgbouncer'] !== 'false';
        }

        // Fallback to discrete connection keys when DATABASE_URL is missing.
        // config/database.php resolves those from the environment against the
        // pgsql block, so we read from pgsql.* for fallbacks.
        if ($host === null) {
            $host = $config->get('database.connections.pgsql.host');
        }
        if ($database === null) {
            $database = $config->get('database.connections.pgsql.database');
        }
        if ($username === null) {
            $username = $config->get('database.connections.pgsql.username');
        }
        if ($sslmode === null) {
            $sslmode = $config->get('database.connections.pgsql.sslmode');
        }

        $applicationName = $config->get('database.connections.pgsql.application_name');

        $roleValue = (string) ($config->get('database.role') ?? 'app');
        $role = PostgresRole::tryFrom($roleValue) ?? PostgresRole::App;

        return new self(
            host: $host !== null ? (string) $host : null,
            database: $database !== null ? (string) $database : null,
            username: $username !== null ? (string) $username : null,
            sslmode: $sslmode !== null ? (string) $sslmode : null,
            channelBinding: $channelBinding !== null ? (string) $channelBinding : null,
            applicationName: $applicationName !== null ? (string) $applicationName : null,
            role: $role,
            isPooled: $isPooled,
        );
    }

    /**
     * Whether the connection is configured with sslmode=require or stricter.
     */
    public function hasSecureSslMode(): bool
    {
        if ($this->sslmode === null) {
            return false;
        }
        $mode = strtolower($this->sslmode);

        return in_array($mode, ['require', 'verify-ca', 'verify-full'], true);
    }

    /**
     * Whether the server is reached over a network that is not the local
     * host or a private container network.
     *
     * This is what decides whether TLS is mandatory. The substrate is
     * reached over the Docker bridge (`postgres:5432`), where traffic never
     * leaves the host and libpq would fail to negotiate TLS against a
     * server that does not offer it. Demanding sslmode=require there would
     * make /health permanently red for a perfectly healthy connection.
     *
     * A remote host — anything that is not loopback, a single-label
     * container service name, or an RFC1918 private address — MUST use
     * sslmode >= require.
     */
    public function isLocalTransport(): bool
    {
        $host = $this->host;

        if ($host === null || $host === '') {
            // No host at all means a unix socket / local default.
            return true;
        }

        $host = strtolower(trim($host));

        if (in_array($host, ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true)) {
            return true;
        }

        // Single-label hostname = a Docker Compose service name.
        if (! str_contains($host, '.')) {
            return true;
        }

        // RFC1918 private ranges.
        if (preg_match('/^10\./', $host) === 1
            || preg_match('/^192\.168\./', $host) === 1
            || preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $host) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Whether this connection must be TLS-protected.
     *
     * True only for a remote host; a local/private transport is exempt.
     */
    public function requiresTls(): bool
    {
        return ! $this->isLocalTransport();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'host' => $this->host ?? '(not set)',
            'database' => $this->database ?? '(not set)',
            'username' => $this->username ?? '(not set)',
            'role' => $this->role->label(),
            'sslmode' => $this->sslmode ?? '(not set)',
            'channel_binding' => $this->channelBinding ?? '(not set)',
            'application_name' => $this->applicationName ?? '(not set)',
            'is_pooled' => $this->isPooled,
            'requires_tls' => $this->requiresTls(),
        ];
    }
}

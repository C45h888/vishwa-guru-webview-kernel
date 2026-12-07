<?php

declare(strict_types=1);

namespace App\Persistence\Postgres\ValueObjects;

/**
 * Closed vocabulary of the database role tiers this project uses.
 *
 * Doctrine: documented role separation (in architecture.md) lives in code
 * as a type. Every connection is one of these three roles; the role is
 * parsed once at config time and surfaces in /health JSON and
 * `temple:postgres:ping` output so operators can verify which role the
 * runtime is actually using.
 *
 * Mapping to env: DB_ROLE env string -> enum case via PostgresRole::tryFrom().
 *
 * On the self-hosted substrate the concrete grants are:
 *   - `laravel_migrate` — DDL only. Used for `php artisan migrate`.
 *   - `laravel_app`     — read-write. Used at request time.
 *
 * Role grant model (operator-side, not enforced in code):
 *   - Migrate: DDL only (migrations, schema changes).
 *   - App:     Read-write for the runtime application.
 *   - Reader:  Read-only for future read replicas / reporting.
 */
enum PostgresRole: string
{
    case Migrate = 'migrate';
    case App = 'app';
    case Reader = 'reader';

    /**
     * Whether this role is permitted to run DDL statements (CREATE/ALTER/DROP).
     * Used by diagnostics + ops tooling to warn when the runtime is
     * connected with a DDL-capable role (anti-pattern — runtime should
     * never own DDL).
     */
    public function requiresDdl(): bool
    {
        return $this === self::Migrate;
    }

    /**
     * Human-readable description for CLI / JSON output.
     */
    public function label(): string
    {
        return match ($this) {
            self::Migrate => 'migrate (DDL only)',
            self::App => 'app (read-write)',
            self::Reader => 'reader (read-only)',
        };
    }
}

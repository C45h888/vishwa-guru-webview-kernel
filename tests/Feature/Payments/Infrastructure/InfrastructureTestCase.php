<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Infrastructure;

use App\Persistence\Infrastructure\LaravelDbAdapter;
use App\Shared\ValueObjects\ProjectId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base for all persistence integration tests.
 *
 * RefreshDatabase runs the SQLite migration (2026_07_16_000002) before
 * each test, giving each test a clean schema-backed in-memory DB.
 * The adapter delegates to whatever DB connection Laravel resolves —
 * phpunit.xml sets DB_CONNECTION=sqlite + DB_DATABASE=:memory:,
 * so this is the SQLite in-memory adapter for all tests.
 */
abstract class InfrastructureTestCase extends TestCase
{
    use RefreshDatabase;

    protected LaravelDbAdapter $adapter;

    protected ProjectId $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        // Use the default connection resolved by Laravel.
        // In tests this is the sqlite in-memory connection;
        // in production it would be pgsql (Neon).
        $this->adapter = new LaravelDbAdapter(
            \Illuminate\Support\Facades\DB::connection(),
        );

        // Every project-scoped repository stamps this on INSERT. phpunit.xml
        // pins PROJECT_ID to a fixed test ULID; the SQLite mirror keeps the
        // column nullable, so the NOT NULL guarantee is Postgres-only and the
        // stamp itself is asserted in the repository tests.
        $this->projectId = ProjectId::fromString((string) config('project.id'));
    }
}

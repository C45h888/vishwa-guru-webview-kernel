<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project scope — DB plane (PostgreSQL, authoritative).
 *
 * Adds the NOT NULL `project_id` column (CHAR(26) ULID) to every
 * project-scoped table, plus the two index shapes the isolation layer needs:
 *
 *   - `<table>_project_id_idx`  — plain btree on (project_id), for scoped scans.
 *   - `<table>_project_key`     — UNIQUE on (project_id, <identity>), which is
 *                                 what composite foreign keys target.
 *
 * Doctrine
 * --------
 * 1. This migration is **idempotent and additive**. It is a no-op against a
 *    database that already carries the isolation layer (the Nhost `appdb`
 *    does), and it upgrades a Neon-shaped database that has no `project_id`.
 *    Existing rows are backfilled from `config('project.id')` before the
 *    NOT NULL constraint is applied.
 *
 * 2. `config('project.id')` MUST be set. A project-scoped write with no
 *    declared project is a misconfiguration, so this migration fails loudly
 *    rather than inventing a scope.
 *
 * 3. **Ownership boundary.** This migration owns the columns and the two
 *    index shapes. It deliberately does NOT create:
 *      - `platform.projects` and the 22 `<table>_project_id_fk` constraints
 *        pointing at it,
 *      - the 26 composite `<table>_<other>_project_fk` constraints,
 *      - the `campaign_progress` view.
 *    Those are owned by the data substrate's isolation migration set and are
 *    enforced there. Duplicating them here would give one constraint two
 *    owners. See AGENTS.md §"Project isolation".
 *
 * 4. `users`, `currencies`, `jobs`, `job_batches`, `failed_jobs`,
 *    `notifications` and `migrations` are intentionally NOT project-scoped.
 *
 * @see database/migrations/2026_12_07_000002_k_bootstrap_add_project_id_sqlite.php
 * @see app/Shared/ValueObjects/ProjectId.php
 */
return new class extends Migration
{
    /**
     * Every project-scoped table, in dependency-neutral alphabetical order.
     *
     * @var list<string>
     */
    private const SCOPED_TABLES = [
        'audit_events',
        'campaigns',
        'cms_media_assets',
        'contact_information',
        'donations',
        'donors',
        'events',
        'failure_states',
        'file_assets',
        'galleries',
        'gallery_images',
        'hero_banner_pages',
        'hero_banners',
        'idempotency_keys',
        'payment_document_assets',
        'payment_providers',
        'payments',
        'receipts',
        'static_page_references',
        'static_pages',
        'trust_identities',
        'webhook_events',
    ];

    /**
     * The UNIQUE index that makes (project_id, <identity>) addressable.
     *
     * Most tables key on their ULID `id`. Three do not:
     *   - `payment_providers` keys on `code`,
     *   - `trust_identities` keys on `key`,
     *   - `hero_banner_pages` is a junction and keys on the pair.
     *
     * `idempotency_keys` is absent on purpose: its identity is already the
     * `key` primary key, so it carries only the plain `project_id` index.
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    private const PROJECT_KEY_INDEXES = [
        'audit_events' => ['audit_events_project_key', ['project_id', 'id']],
        'campaigns' => ['campaigns_project_key', ['project_id', 'id']],
        'cms_media_assets' => ['cms_media_assets_project_key', ['project_id', 'id']],
        'contact_information' => ['contact_information_project_key', ['project_id', 'id']],
        'donations' => ['donations_project_key', ['project_id', 'id']],
        'donors' => ['donors_project_key', ['project_id', 'id']],
        'events' => ['events_project_key', ['project_id', 'id']],
        'failure_states' => ['failure_states_project_key', ['project_id', 'id']],
        'file_assets' => ['file_assets_project_key', ['project_id', 'id']],
        'galleries' => ['galleries_project_key', ['project_id', 'id']],
        'gallery_images' => ['gallery_images_project_key', ['project_id', 'id']],
        'hero_banner_pages' => ['hero_banner_pages_project_pair_key', ['project_id', 'hero_banner_id', 'static_page_id']],
        'hero_banners' => ['hero_banners_project_key', ['project_id', 'id']],
        'payment_document_assets' => ['payment_document_assets_project_key', ['project_id', 'id']],
        'payment_providers' => ['payment_providers_project_key', ['project_id', 'code']],
        'payments' => ['payments_project_key', ['project_id', 'id']],
        'receipts' => ['receipts_project_key', ['project_id', 'id']],
        'static_page_references' => ['static_page_references_project_key', ['project_id', 'id']],
        'static_pages' => ['static_pages_project_key', ['project_id', 'id']],
        'trust_identities' => ['trust_identities_project_key', ['project_id', 'key']],
        'webhook_events' => ['webhook_events_project_key', ['project_id', 'id']],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $projectId = $this->resolveProjectId();

        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                // A partially migrated database. Nothing to scope yet.
                continue;
            }

            $this->addColumn($table, $projectId);
            $this->addIndexes($table);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Destructive. This will FAIL while the substrate's composite foreign
        // keys still reference the `<table>_project_key` unique indexes —
        // which is the intended behaviour: dropping the scope out from under
        // live isolation constraints must not happen silently.
        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'project_id')) {
                continue;
            }

            $keyIndex = self::PROJECT_KEY_INDEXES[$table][0] ?? null;
            if ($keyIndex !== null) {
                DB::statement('DROP INDEX IF EXISTS '.$keyIndex);
            }
            DB::statement('DROP INDEX IF EXISTS '.$table.'_project_id_idx');
            DB::statement('ALTER TABLE '.$table.' DROP COLUMN IF EXISTS project_id');
        }
    }

    /**
     * Add the column, backfill it, then tighten it to NOT NULL.
     *
     * The three steps are separate because Postgres cannot add a NOT NULL
     * column without a default to a table that already holds rows, and a
     * permanent default would let a write that forgets to stamp its project
     * silently succeed.
     */
    private function addColumn(string $table, string $projectId): void
    {
        if (! Schema::hasColumn($table, 'project_id')) {
            DB::statement('ALTER TABLE '.$table.' ADD COLUMN project_id CHAR(26) NULL');
        }

        DB::statement(
            'UPDATE '.$table.' SET project_id = :project_id WHERE project_id IS NULL',
            ['project_id' => $projectId],
        );

        if ($this->isNullable($table, 'project_id')) {
            DB::statement('ALTER TABLE '.$table.' ALTER COLUMN project_id SET NOT NULL');
        }

        DB::statement(
            "COMMENT ON COLUMN {$table}.project_id IS
             'Project scope this row belongs to. Stamped by the application from config(project.id); enforced NOT NULL here.'"
        );
    }

    private function addIndexes(string $table): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS '.$table.'_project_id_idx ON '.$table.' (project_id)'
        );

        $keyIndex = self::PROJECT_KEY_INDEXES[$table] ?? null;
        if ($keyIndex === null) {
            return;
        }

        [$indexName, $columns] = $keyIndex;

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS '.$indexName
            .' ON '.$table.' ('.implode(', ', $columns).')'
        );
    }

    private function isNullable(string $table, string $column): bool
    {
        $row = DB::selectOne(
            'SELECT is_nullable FROM information_schema.columns
             WHERE table_schema = current_schema() AND table_name = :table AND column_name = :column',
            ['table' => $table, 'column' => $column],
        );

        return $row !== null && $row->is_nullable === 'YES';
    }

    private function resolveProjectId(): string
    {
        $configured = config('project.id');

        if (! is_string($configured) || trim($configured) === '') {
            throw new RuntimeException(
                'Cannot add project scope: config(project.id) is empty. '
                .'Set PROJECT_ID in the environment before running this migration.'
            );
        }

        // Validate through the same value object the repositories use, so a
        // malformed PROJECT_ID fails here rather than half-way through.
        return \App\Shared\ValueObjects\ProjectId::fromString(trim($configured))->value();
    }
};

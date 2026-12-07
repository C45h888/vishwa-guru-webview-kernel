<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project scope — SQLite test mirror.
 *
 * Mirrors 2026_12_07_000001 (postgres): adds `project_id` to every
 * project-scoped table and creates the same two index shapes.
 *
 * Two deliberate differences from the Postgres migration, both forced by
 * SQLite and both documented rather than hidden:
 *
 *   1. **The column stays NULLABLE.** SQLite cannot `ALTER TABLE ... ALTER
 *      COLUMN ... SET NOT NULL`, and the only way to add a NOT NULL column
 *      to an existing table is with a permanent DEFAULT — which would let a
 *      repository that forgets to stamp its project silently succeed. Keeping
 *      it nullable and asserting the stamp in tests is the honest mirror.
 *      Postgres remains authoritative for the NOT NULL constraint.
 *
 *   2. **No `platform.projects` registry, no composite foreign keys, no
 *      `campaign_progress` view** — same ownership boundary as the Postgres
 *      migration. Those belong to the data substrate.
 *
 * @see database/migrations/2026_12_07_000001_k_bootstrap_add_project_id_postgres.php
 */
return new class extends Migration
{
    /**
     * Kept in sync with the Postgres migration's SCOPED_TABLES.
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
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        $projectId = $this->resolveProjectId();

        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (! Schema::hasColumn($table, 'project_id')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->char('project_id', 26)->nullable();
                });
            }

            // No-op on the empty tables RefreshDatabase gives us, but keeps
            // the mirror correct for a SQLite database that already has rows.
            DB::statement(
                'UPDATE '.$table.' SET project_id = :project_id WHERE project_id IS NULL',
                ['project_id' => $projectId],
            );

            $this->addIndexes($table);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'project_id')) {
                continue;
            }

            $keyIndex = self::PROJECT_KEY_INDEXES[$table][0] ?? null;
            if ($keyIndex !== null) {
                DB::statement('DROP INDEX IF EXISTS '.$keyIndex);
            }
            DB::statement('DROP INDEX IF EXISTS '.$table.'_project_id_idx');

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('project_id');
            });
        }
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

    private function resolveProjectId(): string
    {
        $configured = config('project.id');

        if (! is_string($configured) || trim($configured) === '') {
            throw new RuntimeException(
                'Cannot add project scope: config(project.id) is empty. '
                .'Set PROJECT_ID in the environment before running this migration.'
            );
        }

        return \App\Shared\ValueObjects\ProjectId::fromString(trim($configured))->value();
    }
};

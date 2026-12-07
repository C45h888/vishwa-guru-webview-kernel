<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * temple:migrations:reconcile — repairs the `k_<kernel>_` rename drift.
 *
 * The scenario under test is the one verified against production: the
 * `migrations` table still holds pre-prefix names while the files on disk
 * carry the `k_<kernel>_` segment, so Laravel reads the renamed files as
 * pending and would re-run them against a schema that already has their
 * effects.
 *
 * @covers \App\Console\Commands\ReconcileMigrationNamesCommand
 */
final class ReconcileMigrationNamesCommandTest extends TestCase
{
    use RefreshDatabase;

    /** A current filename: `<timestamp>_k_<kernel>_<slug>`. */
    private const CURRENT = '2026_07_16_000001_k_bootstrap_create_v1_schema_postgres';

    /** What the same file was called before the convention landed. */
    private const LEGACY = '2026_07_16_000001_create_v1_schema_postgres';

    private function seedMigrations(array $rows): void
    {
        DB::table('migrations')->insert($rows);
    }

    /**
     * RefreshDatabase runs every migration, so `migrations` is already full of
     * current-name rows. These tests assert on an exact row set, so start from
     * an empty table.
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('migrations')->delete();
    }

    private function recorded(): array
    {
        return DB::table('migrations')->orderBy('id')->pluck('migration')->all();
    }

    public function test_dry_run_reports_the_rename_without_writing(): void
    {
        $this->seedMigrations([['migration' => self::LEGACY, 'batch' => 1]]);

        $this->artisan('temple:migrations:reconcile', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertSame([self::LEGACY], $this->recorded());
    }

    public function test_renames_a_legacy_row_to_the_current_filename(): void
    {
        $this->seedMigrations([['migration' => self::LEGACY, 'batch' => 1]]);

        $this->artisan('temple:migrations:reconcile', ['--force' => true])
            ->assertSuccessful();

        $this->assertSame([self::CURRENT], $this->recorded());
    }

    public function test_leaves_already_current_rows_untouched(): void
    {
        $this->seedMigrations([['migration' => self::CURRENT, 'batch' => 1]]);

        $this->artisan('temple:migrations:reconcile', ['--force' => true])
            ->assertSuccessful();

        $this->assertSame([self::CURRENT], $this->recorded());
    }

    public function test_is_idempotent(): void
    {
        $this->seedMigrations([['migration' => self::LEGACY, 'batch' => 1]]);

        $this->artisan('temple:migrations:reconcile', ['--force' => true])->assertSuccessful();
        $this->artisan('temple:migrations:reconcile', ['--force' => true])->assertSuccessful();

        $this->assertSame([self::CURRENT], $this->recorded());
    }

    public function test_reports_orphans_without_deleting_them(): void
    {
        $this->seedMigrations([
            ['migration' => '2020_01_01_000000_removed_long_ago', 'batch' => 1],
        ]);

        $this->artisan('temple:migrations:reconcile', ['--force' => true])
            ->assertSuccessful();

        // An orphan is reported, never silently dropped — the operator decides.
        $this->assertSame(['2020_01_01_000000_removed_long_ago'], $this->recorded());
    }

    public function test_record_asserts_an_applied_but_unrecorded_migration(): void
    {
        // The production case: receipts.access_token exists but its migration
        // row does not, so `migrate` would try to add the column again.
        $pending = '2026_08_07_000001_k_payments_add_receipt_access_token';

        $this->artisan('temple:migrations:reconcile', [
            '--record' => [$pending],
            '--force' => true,
        ])->assertSuccessful();

        $this->assertContains($pending, $this->recorded());
    }

    public function test_record_refuses_a_name_that_is_not_a_local_migration(): void
    {
        $this->artisan('temple:migrations:reconcile', [
            '--record' => ['2026_01_01_000000_k_bootstrap_does_not_exist'],
            '--force' => true,
        ])->assertSuccessful();

        $this->assertSame([], $this->recorded());
    }

    public function test_record_does_not_duplicate_an_already_recorded_migration(): void
    {
        $this->seedMigrations([['migration' => self::CURRENT, 'batch' => 1]]);

        $this->artisan('temple:migrations:reconcile', [
            '--record' => [self::CURRENT],
            '--force' => true,
        ])->assertSuccessful();

        $this->assertSame([self::CURRENT], $this->recorded());
    }
}

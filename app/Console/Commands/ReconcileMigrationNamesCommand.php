<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * temple:migrations:reconcile — repair migration-name drift.
 *
 * ## Why this exists
 *
 * The repository renamed its migration files to carry a `k_<kernel>_` segment
 * (see AGENTS.md §"Migration Filename Convention"), but the `migrations` table
 * in every already-migrated database still holds the OLD names. Laravel
 * decides what is pending by comparing migration FILE NAMES against the
 * `migrations` table — it never looks at the class inside the file — so the
 * renamed files all read as "pending" and `php artisan migrate` tries to
 * re-run them against a schema that already has their effects.
 *
 * Verified drift on the Nhost `appdb` (and, before cutover, on the Neon
 * database it replaced): 14 recorded rows use pre-prefix names, which makes
 * 17 of the 26 local files appear unapplied.
 *
 * ## What it does
 *
 * 1. **Renames** recorded rows from the legacy name to the current filename
 *    when the two differ only by the `k_<kernel>_` segment.
 * 2. **Reports** recorded rows that match no local file at all (orphans).
 * 3. **Reports** local files that are still pending after the rename, so the
 *    operator can see exactly what `migrate` would attempt next.
 * 4. **Records** a migration the operator asserts was already applied but was
 *    never written to the table (`--record=`). This is required for
 *    `2026_08_07_000001_k_payments_add_receipt_access_token`, whose
 *    `receipts.access_token` column exists in both databases while its
 *    migration row does not.
 *
 * It never runs a migration and never touches a schema. Use `--dry-run` to
 * see the plan without writing.
 */
final class ReconcileMigrationNamesCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'temple:migrations:reconcile
        {--dry-run : Print the plan without writing anything}
        {--record=* : Assert that the named migration was already applied but never recorded}
        {--force : Skip the production confirmation prompt}';

    protected $description = 'Reconcile the migrations table with the current migration filenames (repairs k_<kernel>_ rename drift).';

    /**
     * A current migration filename: `<timestamp>_k_<kernel>_<slug>`.
     */
    private const CURRENT_PATTERN = '/^(\d{4}_\d{2}_\d{2}_\d{6})_k_([a-z]+)_(.+)$/';

    public function handle(): int
    {
        if (! Schema::hasTable('migrations')) {
            $this->components->error('No `migrations` table on this connection. Nothing to reconcile.');

            return self::FAILURE;
        }

        $local = $this->localMigrationNames();
        $recorded = $this->recordedMigrationNames();

        $plan = $this->buildPlan($local, $recorded);

        $this->renderPlan($plan);

        $writes = $plan['renames'] !== [] || $this->recordableAssertions($plan) !== [];

        if ($this->option('dry-run')) {
            $this->components->info('Dry run — nothing written.');

            return self::SUCCESS;
        }

        if (! $writes) {
            $this->components->info('Nothing to reconcile.');

            return self::SUCCESS;
        }

        if (! $this->confirmToProceed()) {
            $this->components->warn('Aborted.');

            return self::FAILURE;
        }

        $this->applyRenames($plan['renames']);
        $this->applyRecordAssertions($plan);

        $this->components->info('Reconciled.');

        return self::SUCCESS;
    }

    /**
     * Current migration filenames, keyed by name.
     *
     * @return array<string, true>
     */
    private function localMigrationNames(): array
    {
        $names = [];

        foreach (glob(database_path('migrations/*.php')) ?: [] as $path) {
            $names[basename($path, '.php')] = true;
        }

        ksort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function recordedMigrationNames(): array
    {
        return DB::table('migrations')
            ->orderBy('id')
            ->pluck('migration')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();
    }

    /**
     * Strip the `k_<kernel>_` segment from a current filename.
     *
     * Returns null when the filename does not carry the segment, which is
     * how pre-convention files are left alone.
     */
    private function legacyNameFor(string $current): ?string
    {
        if (preg_match(self::CURRENT_PATTERN, $current, $matches) !== 1) {
            return null;
        }

        return $matches[1].'_'.$matches[3];
    }

    /**
     * @param  array<string, true>  $local
     * @param  list<string>  $recorded
     * @return array{renames: array<string, string>, orphans: list<string>, pending: list<string>}
     */
    private function buildPlan(array $local, array $recorded): array
    {
        $legacyToCurrent = [];
        foreach (array_keys($local) as $current) {
            $legacy = $this->legacyNameFor($current);
            if ($legacy !== null && $legacy !== $current) {
                $legacyToCurrent[$legacy] = $current;
            }
        }

        $renames = [];
        $orphans = [];
        $satisfied = [];

        foreach ($recorded as $name) {
            if (isset($local[$name])) {
                $satisfied[$name] = true;

                continue;
            }

            if (isset($legacyToCurrent[$name])) {
                $current = $legacyToCurrent[$name];
                $renames[$name] = $current;
                $satisfied[$current] = true;

                continue;
            }

            $orphans[] = $name;
        }

        $pending = [];
        foreach (array_keys($local) as $current) {
            if (! isset($satisfied[$current])) {
                $pending[] = $current;
            }
        }

        return ['renames' => $renames, 'orphans' => $orphans, 'pending' => $pending];
    }

    /**
     * @param  array{renames: array<string, string>, orphans: list<string>, pending: list<string>}  $plan
     */
    private function renderPlan(array $plan): void
    {
        if ($plan['renames'] !== []) {
            $this->components->twoColumnDetail(
                '<fg=yellow>Renames</>',
                (string) count($plan['renames']),
            );
            $this->table(
                ['recorded (legacy)', '-> current filename'],
                array_map(
                    static fn (string $from, string $to): array => [$from, $to],
                    array_keys($plan['renames']),
                    array_values($plan['renames']),
                ),
            );
        }

        if ($plan['orphans'] !== []) {
            $this->components->warn('Recorded rows matching no local migration file:');
            foreach ($plan['orphans'] as $orphan) {
                $this->line('  - '.$orphan);
            }
        }

        if ($plan['pending'] !== []) {
            $this->components->warn(
                'Still pending after reconciliation (php artisan migrate would attempt these):'
            );
            foreach ($plan['pending'] as $pending) {
                $this->line('  - '.$pending);
            }
        }
    }

    /**
     * The `--record=` values that are actually actionable.
     *
     * @param  array{renames: array<string, string>, orphans: list<string>, pending: list<string>}  $plan
     * @return list<string>
     */
    private function recordableAssertions(array $plan): array
    {
        /** @var list<string> $requested */
        $requested = (array) $this->option('record');

        if ($requested === []) {
            return [];
        }

        $local = $this->localMigrationNames();
        $actionable = [];

        foreach ($requested as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            if (! isset($local[$name])) {
                $this->components->error("--record={$name}: no such migration file in database/migrations.");

                continue;
            }

            if (! in_array($name, $plan['pending'], true)) {
                $this->components->warn("--record={$name}: already recorded — skipping.");

                continue;
            }

            $actionable[] = $name;
        }

        return $actionable;
    }

    /**
     * @param  array<string, string>  $renames
     */
    private function applyRenames(array $renames): void
    {
        if ($renames === []) {
            return;
        }

        DB::transaction(function () use ($renames): void {
            foreach ($renames as $from => $to) {
                DB::table('migrations')
                    ->where('migration', $from)
                    ->update(['migration' => $to]);
            }
        });

        $this->components->info('Renamed '.count($renames).' migration row(s).');
    }

    /**
     * @param  array{renames: array<string, string>, orphans: list<string>, pending: list<string>}  $plan
     */
    private function applyRecordAssertions(array $plan): void
    {
        $assertions = $this->recordableAssertions($plan);

        if ($assertions === []) {
            return;
        }

        $batch = ((int) DB::table('migrations')->max('batch')) + 1;

        DB::transaction(function () use ($assertions, $batch): void {
            foreach ($assertions as $name) {
                DB::table('migrations')->insert([
                    'migration' => $name,
                    'batch' => $batch,
                ]);
            }
        });

        $this->components->info('Recorded '.count($assertions).' asserted migration(s) in batch '.$batch.'.');
    }
}

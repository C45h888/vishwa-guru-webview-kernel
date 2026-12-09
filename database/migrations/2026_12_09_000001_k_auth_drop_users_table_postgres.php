<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drop the local `users` table (PostgreSQL).
 *
 * Identity is owned by Nhost Auth and admin authorisation is derived live
 * from the substrate's project registry — no code path reads this table
 * anymore (verified: zero references, zero foreign keys). The table is
 * dead weight with a stale credential store inside it.
 *
 * The original create-users migrations stay in place, so migration history
 * remains accurate. A pre-drop pg_dump of the table is kept with the
 * substrate backups.
 *
 * @see database/migrations/2026_12_09_000002_k_auth_drop_users_table_sqlite.php
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP TABLE IF EXISTS users');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Intentionally a no-op: recreating the table would resurrect a dead
        // credential store. Roll back by restoring the pre-drop pg_dump and
        // re-running the create-users migration.
        if (! Schema::hasTable('users')) {
            throw new RuntimeException(
                'Refusing to recreate the users table. Restore the pre-drop '.
                'pg_dump and re-run 2026_08_02_000011 instead.'
            );
        }
    }
};

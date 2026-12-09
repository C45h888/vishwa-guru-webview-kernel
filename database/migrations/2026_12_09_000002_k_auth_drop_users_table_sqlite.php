<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drop the local `users` table — SQLite test mirror.
 *
 * Mirrors 2026_12_09_000001 (postgres). Guarded to sqlite only, for the
 * same reason every other *_sqlite migration exists: the two drivers never
 * share a migration path.
 *
 * @see database/migrations/2026_12_09_000001_k_auth_drop_users_table_postgres.php
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        Schema::dropIfExists('users');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        // Intentionally a no-op — see the postgres migration.
        if (! Schema::hasTable('users')) {
            throw new RuntimeException(
                'Refusing to recreate the users table. Restore from the '.
                'create-users migration instead.'
            );
        }
    }
};

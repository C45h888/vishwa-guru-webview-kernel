<?php

declare(strict_types=1);

namespace App\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Register console commands.
     *
     * @var array<int, class-string<Command>>
     */
    protected $commands = [
        \App\Console\Commands\ReplaceTrustEmail::class,
        \App\Console\Commands\ReconcileMigrationNamesCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * Phase 2: dumps Redis INFO to the log every minute so ops can see
     * memory pressure, connection count, and keyspace growth without
     * needing to ssh into the Redis box. Doctrine: prefer pulling
     * diagnostics into the application log over exposing Redis CLI
     * to operators.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('temple:redis:info --all-connections --keyspace')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/redis-info.log'));

        // Receipt backfill: dispatch generation for any successfully
        // validated payment that has no receipt (transient job failure,
        // signal lost during a deploy, etc.). Idempotent.
        $schedule->command('receipts:reconcile')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->runInBackground();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/../../routes');
    }
}

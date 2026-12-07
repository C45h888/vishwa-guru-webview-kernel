<?php

declare(strict_types=1);

namespace App\Persistence\Postgres\Console;

use App\Persistence\Postgres\Diagnostics\PostgresDiagnosticsProbe;
use App\Persistence\Postgres\ValueObjects\PostgresConnectionConfig;
use App\Runtime\Diagnostics\HealthCheckResult;
use App\Runtime\Failure\Contracts\FailureReportingContract;
use App\Runtime\Failure\Enums\FailureKind;
use App\Runtime\Failure\Enums\FailureState;
use App\Runtime\Failure\ValueObjects\FailureRecord;
use App\Shared\ValueObjects\Identifier;
use DateTimeImmutable;
use Illuminate\Console\Command;

/**
 * php artisan temple:postgres:ping — deep PostgreSQL introspection.
 *
 * Complements `temple:runtime` (generic subsystem health) with
 * Postgres-specific details: connection metadata, TLS posture, extensions,
 * role, server version. Operators use this for incident triage, role
 * verification, and post-deploy verification.
 *
 * Doctrine:
 *   - Reuses the existing `FailureReportingContract` for failure logging —
 *     no new failure path invented.
 *   - Output NEVER includes the password (PostgresConnectionConfig enforces this).
 *   - Exit 0 if all checks OK; exit 1 if the probe fails.
 */
final class PostgresPingCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'temple:postgres:ping';

    /**
     * @var string
     */
    protected $description = 'Print PostgreSQL connection metadata + extension/role/TLS diagnostics.';

    public function __construct(
        private readonly PostgresConnectionConfig $config,
        private readonly PostgresDiagnosticsProbe $probe,
        private readonly FailureReportingContract $failureRouter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $configRows = [
            ['Host', $this->config->host ?? '(not set)'],
            ['Database', $this->config->database ?? '(not set)'],
            ['Username', $this->config->username ?? '(not set)'],
            ['Role', $this->config->role->label()],
            ['SSL mode', $this->config->sslmode ?? '(not set)'],
            ['Channel binding', $this->config->channelBinding ?? '(not set)'],
            ['Application name', $this->config->applicationName ?? '(not set)'],
            ['Pooled', $this->config->isPooled ? 'yes' : 'no'],
            ['TLS required', $this->config->requiresTls() ? 'yes (remote host)' : 'no (local transport)'],
            ['SSL >= require', $this->config->hasSecureSslMode() ? 'yes' : 'no'],
        ];

        $this->info('PostgreSQL connection metadata:');
        $this->table(['Property', 'Value'], $configRows);

        $this->newLine();

        $result = $this->probe->probe();

        $this->info('PostgreSQL probe results:');
        $this->table(
            ['Probe', 'Status', 'Latency (ms)', 'Detail'],
            [
                [
                    $result->name,
                    $result->isHealthy() ? 'OK' : 'FAIL',
                    (string) round($result->latencyMs, 3),
                    $result->detail ?? '',
                ],
            ],
        );

        if (! $result->isHealthy()) {
            $this->newLine();
            $this->error(sprintf('PostgreSQL probe failed: %s', $result->detail ?? '(no detail)'));

            $this->failureRouter->report(new FailureRecord(
                id: Identifier::generate(),
                kind: FailureKind::ProbeSubsystemDown,
                origin: self::class,
                message: 'temple:postgres:ping detected unhealthy PostgreSQL subsystem',
                previousState: FailureState::Observed,
                context: [
                    'command' => 'temple:postgres:ping',
                    'probe_name' => $result->name,
                    'probe_detail' => $result->detail,
                    'latency_ms' => $result->latencyMs,
                ],
                occurredAt: new DateTimeImmutable(),
            ));

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All PostgreSQL checks OK.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Auth\Recovery\Console;

use App\Auth\Recovery\RecoveryTokenService;
use Illuminate\Console\Command;

/**
 * temple:auth:recovery-token — mint a one-time break-glass login token.
 *
 * Only useful when Nhost Auth is unreachable. The token is printed once and
 * cannot be re-derived; it expires and is single-use.
 */
final class RecoveryTokenCommand extends Command
{
    protected $signature = 'temple:auth:recovery-token
        {--reason= : Why break-glass is being used (recorded in the token)}';

    protected $description = 'Mint a signed, single-use, short-lived recovery login token.';

    public function handle(RecoveryTokenService $tokens): int
    {
        if (! $tokens->enabled()) {
            $this->components->error(
                'Break-glass is disabled. Set AUTH_BREAKGLASS_ENABLED=true first.'
            );

            return self::FAILURE;
        }

        $reason = (string) ($this->option('reason') ?: 'unspecified');

        $token = $tokens->issue($reason);

        $this->components->warn('Single use. Expires in '.$tokens->ttlSeconds().' seconds.');
        $this->components->info('Reason: '.$reason);
        $this->newLine();
        $this->line($token);
        $this->newLine();
        $this->components->warn('Paste this at /login. It cannot be re-derived.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Providers;

use App\Auth\Nhost\Contracts\AdminAuthorizerContract;
use App\Auth\Nhost\Infrastructure\NhostAuthClient;
use App\Auth\Nhost\NhostIdentityService;
use App\Auth\Nhost\NhostSessionGuard;
use App\Auth\Nhost\ProjectMembershipAuthorizer;
use App\Auth\Recovery\Console\RecoveryTokenCommand;
use App\Auth\Recovery\RecoveryTokenService;
use App\Persistence\Contracts\PersistenceAdapterContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

/**
 * AuthServiceProvider — DI wiring for the Auth kernel.
 *
 * Registers the Nhost session guard under the `web` guard, replacing Laravel's
 * Eloquent session guard. Boot order: immediately after PersistenceServiceProvider,
 * because the authorizer binding resolves PersistenceAdapterContract from the
 * Persistence kernel.
 */
final class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NhostAuthClient::class, static function (Application $app): NhostAuthClient {
            return new NhostAuthClient(
                baseUrl: (string) config('auth.nhost.base_url'),
                timeoutSeconds: (int) config('auth.nhost.timeout', 5),
            );
        });

        $this->app->singleton(AdminAuthorizerContract::class, static function (Application $app): AdminAuthorizerContract {
            return new ProjectMembershipAuthorizer(
                persistence: $app->make(PersistenceAdapterContract::class),
                projectId: (string) config('project.id', ''),
                adminRole: (string) config('auth.nhost.admin_membership_role', 'owner'),
            );
        });

        $this->app->singleton(NhostIdentityService::class);
        $this->app->singleton(RecoveryTokenService::class, static function (): RecoveryTokenService {
            return new RecoveryTokenService(
                ttlSeconds: 900,
                enabled: (bool) config('auth.break_glass', false),
            );
        });
    }

    public function boot(): void
    {
        // Replace the default `web` guard. There is no user provider: the
        // session carries a Nhost identity, not a database row.
        Auth::extend('nhost-session', static function (Application $app): NhostSessionGuard {
            return new NhostSessionGuard($app->make('session.store'));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                RecoveryTokenCommand::class,
            ]);
        }
    }

    /**
     * @return array<int, class-string>
     */
    public function provides(): array
    {
        return [
            NhostAuthClient::class,
            AdminAuthorizerContract::class,
            NhostIdentityService::class,
            RecoveryTokenService::class,
        ];
    }
}

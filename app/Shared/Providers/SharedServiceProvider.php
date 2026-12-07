<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use App\Shared\Configuration\ConfigurationRegistry;
use App\Shared\Configuration\LaravelConfiguration;
use App\Shared\Contracts\ConfigurationContract;
use App\Shared\Contracts\EnvironmentContract;
use App\Shared\Environment\LaravelEnvironment;
use App\Shared\Exceptions\ConfigurationException;
use App\Shared\Support\Clock;
use App\Shared\Support\IdentifierGenerator;
use App\Shared\Support\SystemClock;
use App\Shared\Support\UlidGenerator;
use App\Shared\ValueObjects\ProjectId;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Core abstractions
        $this->app->singleton(ConfigurationContract::class, LaravelConfiguration::class);
        $this->app->singleton(EnvironmentContract::class, LaravelEnvironment::class);

        // Support utilities
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(IdentifierGenerator::class, UlidGenerator::class);

        // Configuration registry
        $this->app->singleton(ConfigurationRegistry::class);

        // Project scope — resolved lazily so a runtime that never writes
        // (e.g. a read-only console command on a non-project-scoped DB) is
        // not forced to declare a project. The FIRST repository write
        // resolves this and fails loudly if PROJECT_ID is absent or
        // malformed. See config/project.php.
        $this->app->singleton(ProjectId::class, static function (Application $app): ProjectId {
            /** @var ConfigurationContract $config */
            $config = $app->make(ConfigurationContract::class);

            $configured = $config->get('project.id');

            if (! is_string($configured) || trim($configured) === '') {
                throw ConfigurationException::missingKey('project.id');
            }

            return ProjectId::fromString(trim($configured));
        });
    }

    public function boot(): void
    {
        //
    }

    public function provides(): array
    {
        return [
            ConfigurationContract::class,
            EnvironmentContract::class,
            Clock::class,
            IdentifierGenerator::class,
            ConfigurationRegistry::class,
            ProjectId::class,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence\Postgres\ValueObjects;

use App\Persistence\Postgres\ValueObjects\PostgresConnectionConfig;
use App\Persistence\Postgres\ValueObjects\PostgresRole;
use App\Shared\Contracts\ConfigurationContract;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for PostgresConnectionConfig — the password-never-present
 * invariant is the doctrine-critical guarantee.
 */
final class PostgresConnectionConfigTest extends TestCase
{
    private function makeConfig(array $values): ConfigurationContract
    {
        $mock = $this->createMock(ConfigurationContract::class);
        $mock->method('get')->willReturnCallback(
            fn (string $key, mixed $default = null) => $values[$key] ?? $default,
        );

        return $mock;
    }

    #[Test]
    public function parses_host_database_username_from_database_url(): void
    {
        $config = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://app_user:s3cret@db.example.com:5432/temple_trust?sslmode=require&channel_binding=require',
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $this->assertSame('db.example.com', $parsed->host);
        $this->assertSame('temple_trust', $parsed->database);
        $this->assertSame('app_user', $parsed->username);
        $this->assertSame('require', $parsed->sslmode);
        $this->assertSame('require', $parsed->channelBinding);
    }

    #[Test]
    public function the_password_is_never_present_in_the_vo(): void
    {
        $config = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://app_user:s3cret_password_xyz@db.example.com/temple_trust',
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $reflection = new \ReflectionClass($parsed);
        foreach ($reflection->getProperties() as $prop) {
            $this->assertNotSame(
                'password',
                strtolower($prop->getName()),
                "PostgresConnectionConfig must not have a 'password' property (found: {$prop->getName()})",
            );
        }

        $array = $parsed->toArray();
        $this->assertArrayNotHasKey('password', $array);
        foreach ($array as $key => $value) {
            $this->assertStringNotContainsString(
                's3cret_password_xyz',
                (string) $value,
                "Field {$key} must not contain the password",
            );
        }
    }

    #[Test]
    public function falls_back_to_discrete_connection_keys_when_url_is_absent(): void
    {
        // This is the shape the self-hosted substrate connection uses.
        $config = $this->makeConfig([
            'database.connections.pgsql.host' => 'postgres',
            'database.connections.pgsql.database' => 'appdb',
            'database.connections.pgsql.username' => 'laravel_app',
            'database.connections.pgsql.sslmode' => null,
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $this->assertSame('postgres', $parsed->host);
        $this->assertSame('appdb', $parsed->database);
        $this->assertSame('laravel_app', $parsed->username);
        $this->assertNull($parsed->sslmode);
    }

    #[Test]
    public function role_parses_from_the_database_role_key(): void
    {
        $config = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://u:p@h/d',
            'database.role' => 'migrate',
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $this->assertSame(PostgresRole::Migrate, $parsed->role);
    }

    #[Test]
    public function role_defaults_to_app_for_unknown_values(): void
    {
        $config = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://u:p@h/d',
            'database.role' => 'admin', // unknown
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $this->assertSame(PostgresRole::App, $parsed->role);
    }

    #[Test]
    public function is_pooled_detects_pgbouncer_query_flag(): void
    {
        $configWith = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://u:p@h/d?pgbouncer=true',
        ]);
        $configWithout = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://u:p@h/d',
        ]);

        $this->assertTrue(PostgresConnectionConfig::fromConfig($configWith)->isPooled);
        $this->assertFalse(PostgresConnectionConfig::fromConfig($configWithout)->isPooled);
    }

    #[Test]
    public function hasSecureSslMode_returns_true_only_for_require_or_stricter(): void
    {
        $secure = $this->makeConfig(['database.connections.pgsql.url' => 'postgresql://u:p@h/d?sslmode=require']);
        $verifyCa = $this->makeConfig(['database.connections.pgsql.url' => 'postgresql://u:p@h/d?sslmode=verify-ca']);
        $verifyFull = $this->makeConfig(['database.connections.pgsql.url' => 'postgresql://u:p@h/d?sslmode=verify-full']);
        $prefer = $this->makeConfig(['database.connections.pgsql.url' => 'postgresql://u:p@h/d?sslmode=prefer']);
        $none = $this->makeConfig(['database.connections.pgsql.url' => 'postgresql://u:p@h/d']);

        $this->assertTrue(PostgresConnectionConfig::fromConfig($secure)->hasSecureSslMode());
        $this->assertTrue(PostgresConnectionConfig::fromConfig($verifyCa)->hasSecureSslMode());
        $this->assertTrue(PostgresConnectionConfig::fromConfig($verifyFull)->hasSecureSslMode());
        $this->assertFalse(PostgresConnectionConfig::fromConfig($prefer)->hasSecureSslMode());
        $this->assertFalse(PostgresConnectionConfig::fromConfig($none)->hasSecureSslMode());
    }

    /**
     * TLS is mandatory only for a remote server. The substrate is reached
     * over the Docker bridge as `postgres:5432`, where demanding
     * sslmode=require would make /health permanently red.
     */
    #[Test]
    public function local_transports_do_not_require_tls(): void
    {
        foreach (['postgres', 'localhost', '127.0.0.1', '10.9.0.5', '192.168.1.10', '172.20.0.6', 'host.docker.internal'] as $host) {
            $parsed = PostgresConnectionConfig::fromConfig($this->makeConfig([
                'database.connections.pgsql.host' => $host,
            ]));

            $this->assertTrue(
                $parsed->isLocalTransport(),
                "Host {$host} should be treated as a local transport",
            );
            $this->assertFalse($parsed->requiresTls(), "Host {$host} must not require TLS");
        }
    }

    #[Test]
    public function remote_hosts_require_tls(): void
    {
        foreach (['db.example.com', 'ep-cool-name.us-east-2.aws.neon.tech', '203.0.113.9'] as $host) {
            $parsed = PostgresConnectionConfig::fromConfig($this->makeConfig([
                'database.connections.pgsql.host' => $host,
            ]));

            $this->assertFalse(
                $parsed->isLocalTransport(),
                "Host {$host} should be treated as remote",
            );
            $this->assertTrue($parsed->requiresTls(), "Host {$host} must require TLS");
        }
    }

    #[Test]
    public function application_name_parses_from_the_pgsql_block(): void
    {
        $config = $this->makeConfig([
            'database.connections.pgsql.url' => 'postgresql://u:p@h/d',
            'database.connections.pgsql.application_name' => 'temple-trust',
        ]);

        $parsed = PostgresConnectionConfig::fromConfig($config);

        $this->assertSame('temple-trust', $parsed->applicationName);
    }

    #[Test]
    public function toArray_renders_missing_fields_as_not_set(): void
    {
        $parsed = PostgresConnectionConfig::fromConfig($this->makeConfig([]));

        $array = $parsed->toArray();

        $this->assertSame('(not set)', $array['host']);
        $this->assertSame('(not set)', $array['database']);
        $this->assertSame('(not set)', $array['username']);
        $this->assertSame('app (read-write)', $array['role']); // default
        $this->assertSame('(not set)', $array['sslmode']);
    }
}

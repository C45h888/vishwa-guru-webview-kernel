<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Nhost;

use App\Auth\Nhost\ProjectMembershipAuthorizer;
use App\Persistence\Contracts\PersistenceAdapterContract;
use App\Shared\Support\Result;
use App\Shared\ValueObjects\Identifier;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ProjectMembershipAuthorizer — the single admin decision.
 *
 * Doctrine under test: fail closed. A registry that cannot be read denies
 * access; it never allows.
 *
 * @covers \App\Auth\Nhost\ProjectMembershipAuthorizer
 */
final class ProjectMembershipAuthorizerTest extends TestCase
{
    private function adapterReturning(Result $result): PersistenceAdapterContract
    {
        return new class($result) implements PersistenceAdapterContract {
            public function __construct(private readonly Result $result) {}

            public function connect(): Result { return Result::success(null); }
            public function disconnect(): Result { return Result::success(null); }
            public function isConnected(): bool { return true; }
            public function transaction(callable $callback): Result
            {
                return Result::success($callback());
            }

            public function driver(): string { return 'sqlite'; }
            public function identifier(): Identifier { return Identifier::generate(); }
            public function connectionMetadata(): Result { return Result::success([]); }
            public function query(string $sql, array $params = []): Result { return $this->result; }
            public function execute(string $sql, array $params = []): Result { return Result::success(0); }
        };
    }

    private function authorizer(Result $result): ProjectMembershipAuthorizer
    {
        return new ProjectMembershipAuthorizer(
            persistence: $this->adapterReturning($result),
            projectId: '01M71YVC337C0NQQ9FY8B3NH2H',
            adminRole: 'owner',
        );
    }

    #[Test]
    public function grants_when_an_active_membership_row_exists(): void
    {
        $authorizer = $this->authorizer(Result::success([['authorised' => 1]]));

        $this->assertTrue($authorizer->isAdmin('some-nhost-user-id'));
    }

    #[Test]
    public function denies_when_no_membership_row_exists(): void
    {
        $authorizer = $this->authorizer(Result::success([]));

        $this->assertFalse($authorizer->isAdmin('some-nhost-user-id'));
    }

    #[Test]
    public function denies_when_the_registry_query_fails(): void
    {
        $authorizer = $this->authorizer(Result::failure('connection refused'));

        $this->assertFalse($authorizer->isAdmin('some-nhost-user-id'));
    }

    #[Test]
    public function denies_when_the_project_is_unconfigured(): void
    {
        $authorizer = new ProjectMembershipAuthorizer(
            persistence: $this->adapterReturning(Result::success([['authorised' => 1]])),
            projectId: '',
            adminRole: 'owner',
        );

        $this->assertFalse($authorizer->isAdmin('some-nhost-user-id'));
    }

    #[Test]
    public function denies_an_empty_user_id(): void
    {
        $authorizer = $this->authorizer(Result::success([['authorised' => 1]]));

        $this->assertFalse($authorizer->isAdmin(''));
    }
}

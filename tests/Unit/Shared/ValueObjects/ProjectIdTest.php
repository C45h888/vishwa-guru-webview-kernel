<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\ValueObjects;

use App\Shared\ValueObjects\ProjectId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * ProjectId — the project scope stamped on every project-scoped write.
 *
 * @covers \App\Shared\ValueObjects\ProjectId
 */
class ProjectIdTest extends TestCase
{
    /** A valid 26-char Crockford Base32 ULID. */
    private const VALID = '01M71YVC337C0NQQ9FY8B3NH2H';

    public function testAcceptsAValidUlid(): void
    {
        $id = ProjectId::fromString(self::VALID);

        $this->assertSame(self::VALID, $id->value());
        $this->assertSame(self::VALID, $id->toString());
        $this->assertSame(self::VALID, (string) $id);
    }

    public function testNormalisesToUppercase(): void
    {
        $id = ProjectId::fromString(strtolower(self::VALID));

        $this->assertSame(self::VALID, $id->value());
    }

    public function testRejectsTooShort(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProjectId::fromString('01M71YVC337');
    }

    public function testRejectsTooLong(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProjectId::fromString(self::VALID.'X');
    }

    public function testRejectsNonCrockfordCharacters(): void
    {
        // Crockford Base32 excludes I, L, O and U.
        foreach (['I', 'L', 'O', 'U'] as $bad) {
            $candidate = '01M71YVC337C0NQQ9FY8B3NH2'.$bad;

            try {
                ProjectId::fromString($candidate);
                $this->fail("Expected InvalidArgumentException for character {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRejectsEmptyString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProjectId::fromString('');
    }

    public function testGenerateProducesAValidUlid(): void
    {
        $id = ProjectId::generate();

        $this->assertSame(26, strlen($id->value()));
        $this->assertSame($id->value(), ProjectId::fromString($id->value())->value());
    }

    public function testEqualsComparesByValue(): void
    {
        $a = ProjectId::fromString(self::VALID);
        $b = ProjectId::fromString(self::VALID);
        $c = ProjectId::generate();

        $this->assertTrue($a->equals($b));
        $this->assertFalse($a->equals($c));
    }

    public function testConstructorIsNotPubliclyReachable(): void
    {
        // The constructor is private on purpose: callers must go through
        // fromString()/generate() so validation cannot be bypassed.
        $constructor = (new \ReflectionClass(ProjectId::class))->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());
    }
}

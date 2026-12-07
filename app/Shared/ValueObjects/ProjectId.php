<?php

declare(strict_types=1);

namespace App\Shared\ValueObjects;

use App\Shared\Contracts\ValueObjectContract;
use App\Shared\Support\UlidGenerator;
use InvalidArgumentException;

/**
 * The project scope this runtime writes as.
 *
 * Every project-scoped table carries a NOT NULL `project_id` column of type
 * CHAR(26) — the same ULID shape as {@see Identifier}, because the project
 * registry (`platform.projects`) keys on a ULID.
 *
 * Doctrine:
 *   - Immutable and self-validating, like every other value object.
 *   - Constructed only through {@see self::fromString()} or
 *     {@see self::generate()}; the constructor is private so a caller cannot
 *     bypass validation.
 *   - Repositories receive this via constructor injection and stamp it on
 *     every INSERT. There is deliberately no static/global accessor: a write
 *     path that cannot name its project should fail to compile, not silently
 *     pick up an ambient one.
 *
 * @see config/project.php — the single source for the configured value.
 */
final class ProjectId implements ValueObjectContract
{
    private function __construct(
        private readonly string $value,
    ) {}

    /**
     * Wrap an existing project id (validates ULID format).
     *
     * @throws InvalidArgumentException when the value is not a 26-char ULID.
     */
    public static function fromString(string $value): self
    {
        if (! UlidGenerator::isValid($value)) {
            throw new InvalidArgumentException(
                'Invalid ProjectId value: '.$value.' (must be a 26-character Crockford Base32 ULID)'
            );
        }

        return new self(strtoupper($value));
    }

    /**
     * Generate a fresh project id.
     *
     * Intended for substrate/bootstrap tooling that registers a NEW project.
     * Application repositories must never call this — they must use the
     * injected, configured instance.
     */
    public static function generate(): self
    {
        return new self(UlidGenerator::generate());
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(ValueObjectContract $other): bool
    {
        return $other instanceof self
            && $other->value === $this->value;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

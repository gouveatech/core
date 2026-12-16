<?php

declare(strict_types=1);

namespace GouveaTech\Core\Container;

use Closure;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;

/** A validated description of one container entry. */
final class Definition
{
    /** @param array<string, mixed> $parameters */
    private function __construct(
        public readonly string $id,
        public readonly Lifetime $lifetime,
        public readonly string $kind,
        public readonly ?string $className = null,
        public readonly ?Closure $factory = null,
        public readonly mixed $instance = null,
        public readonly array $parameters = [],
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public static function autowired(
        string $id,
        string $className,
        Lifetime $lifetime,
        array $parameters = [],
    ): self {
        return new self($id, $lifetime, 'class', $className, null, null, $parameters);
    }

    public static function factory(string $id, Closure $factory, Lifetime $lifetime): self
    {
        return new self($id, $lifetime, 'factory', null, $factory);
    }

    public static function instance(string $id, mixed $instance): self
    {
        return new self($id, Lifetime::SINGLETON, 'instance', null, null, $instance);
    }

    /** Explicit parameter and instance values may contain secrets. */
    public function __serialize(): array
    {
        throw new SensitiveDataSerializationException('Container definitions cannot be serialized.');
    }
}

<?php

declare(strict_types=1);

namespace GouveaTech\Core\Lifecycle;

use Closure;
use Throwable;
use GouveaTech\Core\Exception\ScopeManagerException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;

/** State and cleanup callbacks for one request, command, job, test, or other unit of work. */
final class ExecutionScope
{
    /** @var array<string, mixed> */
    private array $services = [];

    /** @var list<Closure(): void> */
    private array $cleanup = [];

    private bool $closed = false;

    public function __construct(
        public readonly int $id,
        public readonly WorkUnitType $type,
        public readonly string $label = '',
    ) {
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->services);
    }

    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new ScopeManagerException("No scoped service is stored for '{$id}'.");
        }
        return $this->services[$id];
    }

    public function store(string $id, mixed $service): void
    {
        if ($this->closed) {
            throw new ScopeManagerException('Services cannot be stored in a closed execution scope.');
        }
        $this->services[$id] = $service;
    }

    /** Register cleanup to run in reverse order when this work unit ends. */
    public function defer(callable $cleanup): void
    {
        if ($this->closed) {
            throw new ScopeManagerException('Cleanup cannot be added to a closed execution scope.');
        }
        $callback = Closure::fromCallable($cleanup);
        $this->cleanup[] = static function () use ($callback): void {
            $callback();
        };
    }

    /** @return list<Throwable> Cleanup errors are returned so every callback gets a chance to run. */
    public function close(): array
    {
        if ($this->closed) {
            return [];
        }
        $this->closed = true;
        $failures = [];
        foreach (array_reverse($this->cleanup) as $cleanup) {
            try {
                $cleanup();
            } catch (Throwable $failure) {
                $failures[] = $failure;
            }
        }
        $this->cleanup = [];
        $this->services = [];

        return $failures;
    }

    /** Scoped services may contain credentials or tenant data. */
    public function __serialize(): array
    {
        throw new SensitiveDataSerializationException('Execution scope state cannot be serialized.');
    }
}

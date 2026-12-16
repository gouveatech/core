<?php

declare(strict_types=1);

namespace GouveaTech\Core\Container;

use Fiber;
use Throwable;
use WeakMap;
use GouveaTech\Core\Exception\ScopeCleanupException;
use GouveaTech\Core\Exception\ScopeManagerException;
use GouveaTech\Core\Lifecycle\ExecutionScope;
use GouveaTech\Core\Lifecycle\WorkUnitType;

/** Keeps execution scopes separate for the main execution and each Fiber. */
final class ScopeManager
{
    /** @var WeakMap<object, list<ExecutionScope>> */
    private WeakMap $fiberStacks;

    /** @var list<ExecutionScope> */
    private array $mainStack = [];

    /** @var array<int, ExecutionScope> */
    private array $openScopes = [];

    private int $nextId = 0;

    public function __construct()
    {
        $this->fiberStacks = new WeakMap();
    }

    public function current(): ?ExecutionScope
    {
        $stack = $this->stack();

        return $stack === [] ? null : $stack[array_key_last($stack)];
    }

    /** @param callable(ExecutionScope): mixed $operation */
    public function run(WorkUnitType $type, callable $operation, string $label = ''): mixed
    {
        $scope = new ExecutionScope(++$this->nextId, $type, $label);
        $this->push($scope);

        $result = null;
        $workFailure = null;
        try {
            $result = $operation($scope);
        } catch (Throwable $failure) {
            $workFailure = $failure;
        }

        $cleanupFailures = $scope->close();
        $this->pop($scope);

        if ($workFailure !== null && $cleanupFailures !== []) {
            throw new ScopeCleanupException($workFailure, $cleanupFailures);
        }
        if ($workFailure !== null) {
            throw $workFailure;
        }
        if ($cleanupFailures !== []) {
            throw new ScopeCleanupException(null, $cleanupFailures);
        }

        return $result;
    }

    public function activeCount(): int
    {
        return count($this->openScopes);
    }

    /** @return list<Throwable> */
    public function closeAll(): array
    {
        if ($this->activeCount() > 0) {
            throw new ScopeManagerException('Cannot close the container while execution scopes are active.');
        }

        return [];
    }

    private function push(ExecutionScope $scope): void
    {
        $stack = $this->stack();
        $stack[] = $scope;
        $this->setStack($stack);
        $this->openScopes[spl_object_id($scope)] = $scope;
    }

    private function pop(ExecutionScope $scope): void
    {
        $stack = $this->stack();
        $top = $stack === [] ? null : $stack[array_key_last($stack)];
        if ($top !== $scope) {
            throw new ScopeManagerException('Execution scopes must be closed in reverse order.');
        }

        array_pop($stack);
        $this->setStack($stack);
        unset($this->openScopes[spl_object_id($scope)]);
    }

    /** @return list<ExecutionScope> */
    private function stack(): array
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            return $this->mainStack;
        }

        return $this->fiberStacks[$fiber] ?? [];
    }

    /** @param list<ExecutionScope> $stack */
    private function setStack(array $stack): void
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $this->mainStack = $stack;
            return;
        }

        $this->fiberStacks[$fiber] = $stack;
    }
}

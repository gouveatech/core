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

    /** @var WeakMap<object, true> */
    private WeakMap $cancelledFibers;

    /** @var list<ExecutionScope> */
    private array $mainStack = [];

    /** @var array<int, ExecutionScope> */
    private array $openScopes = [];

    private ?ExecutionScope $cleanupScopeOverride = null;

    /** @var Fiber<mixed, mixed, mixed, mixed>|null */
    private ?Fiber $cleanupScopeOverrideFiber = null;

    private bool $cleanupScopeOverrideOnMain = false;

    private int $nextId = 0;

    public function __construct()
    {
        $this->fiberStacks = new WeakMap();
        $this->cancelledFibers = new WeakMap();
    }

    public function current(): ?ExecutionScope
    {
        $currentFiber = Fiber::getCurrent();
        if ($this->cleanupScopeOverride !== null
            && ($currentFiber === null
                ? $this->cleanupScopeOverrideOnMain
                : $this->cleanupScopeOverrideFiber === $currentFiber)) {
            return $this->cleanupScopeOverride;
        }
        $stack = $this->stack();

        return $stack === [] ? null : $stack[array_key_last($stack)];
    }

    /** @param callable(ExecutionScope): mixed $operation */
    public function run(WorkUnitType $type, callable $operation, string $label = ''): mixed
    {
        if ($this->isCancelled()) {
            throw new ScopeManagerException('A cancelled Fiber cannot start another execution scope.');
        }

        $scope = new ExecutionScope(++$this->nextId, $type, $label);
        $this->push($scope);

        $result = null;
        $workFailure = null;
        try {
            $result = $operation($scope);
        } catch (Throwable $failure) {
            $workFailure = $failure;
        } finally {
            $cleanupFailures = $scope->close();
            $this->pop($scope);
        }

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

    /**
     * Close all scopes belonging to a suspended Fiber. This releases scoped resources immediately,
     * even while an external reference keeps the native Fiber alive; it does not terminate that Fiber.
     */
    /** @param Fiber<mixed, mixed, mixed, mixed> $fiber */
    public function closeFiberScopes(Fiber $fiber): void
    {
        if ($fiber === Fiber::getCurrent()) {
            throw new ScopeManagerException('A Fiber cannot close its own scopes while it is running.');
        }
        if ($fiber->isTerminated() || !$fiber->isStarted()) {
            return;
        }
        if (!$fiber->isSuspended()) {
            throw new ScopeManagerException('Only a suspended Fiber can have its scopes closed externally.');
        }

        $stack = $this->fiberStacks[$fiber] ?? [];
        if ($stack === []) {
            return;
        }

        $this->cancelledFibers[$fiber] = true;
        unset($this->fiberStacks[$fiber]);
        $failures = [];
        foreach (array_reverse($stack) as $scope) {
            $previousOverride = $this->cleanupScopeOverride;
            $previousOverrideFiber = $this->cleanupScopeOverrideFiber;
            $previousOverrideOnMain = $this->cleanupScopeOverrideOnMain;
            $this->cleanupScopeOverride = $scope;
            $this->cleanupScopeOverrideFiber = Fiber::getCurrent();
            $this->cleanupScopeOverrideOnMain = $this->cleanupScopeOverrideFiber === null;
            try {
                foreach ($scope->close() as $failure) {
                    $failures[] = $failure;
                }
            } finally {
                $this->cleanupScopeOverride = $previousOverride;
                $this->cleanupScopeOverrideFiber = $previousOverrideFiber;
                $this->cleanupScopeOverrideOnMain = $previousOverrideOnMain;
            }
            unset($this->openScopes[spl_object_id($scope)]);
        }

        if ($failures !== []) {
            throw new ScopeCleanupException(null, $failures);
        }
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
        $scopeId = spl_object_id($scope);
        if (!array_key_exists($scopeId, $this->openScopes)) {
            return;
        }
        $stack = $this->stack();
        $top = $stack === [] ? null : $stack[array_key_last($stack)];
        if ($top !== $scope) {
            throw new ScopeManagerException('Execution scopes must be closed in reverse order.');
        }

        array_pop($stack);
        $this->setStack($stack);
        unset($this->openScopes[$scopeId]);
    }

    /** @return list<ExecutionScope> */
    private function stack(): array
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            return $this->mainStack;
        }

        if (isset($this->cancelledFibers[$fiber])) {
            return [];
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

        if (isset($this->cancelledFibers[$fiber])) {
            if ($stack !== []) {
                throw new ScopeManagerException('A cancelled Fiber cannot restore an execution scope.');
            }
            unset($this->fiberStacks[$fiber]);
            return;
        }

        $this->fiberStacks[$fiber] = $stack;
    }

    private function isCancelled(): bool
    {
        $fiber = Fiber::getCurrent();

        return $fiber !== null && isset($this->cancelledFibers[$fiber]);
    }
}

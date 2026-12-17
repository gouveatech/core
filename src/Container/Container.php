<?php

declare(strict_types=1);

namespace GouveaTech\Core\Container;

use Fiber;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;
use Throwable;
use WeakMap;
use GouveaTech\Core\Exception\AliasCycleException;
use GouveaTech\Core\Exception\AmbiguousDependencyException;
use GouveaTech\Core\Exception\CaptiveDependencyException;
use GouveaTech\Core\Exception\CircularDependencyException;
use GouveaTech\Core\Exception\ConcurrentResolutionException;
use GouveaTech\Core\Exception\ContainerException;
use GouveaTech\Core\Exception\ContainerFrozenException;
use GouveaTech\Core\Exception\InvalidDefinitionException;
use GouveaTech\Core\Exception\NotFoundException;
use GouveaTech\Core\Exception\ScopeNotActiveException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;
use GouveaTech\Core\Exception\UnboundInterfaceException;
use GouveaTech\Core\Exception\UnresolvableClassException;
use GouveaTech\Core\Exception\UnresolvableParameterException;
use GouveaTech\Core\Lifecycle\ExecutionScope;
use GouveaTech\Core\Lifecycle\WorkUnitType;

/** A PSR-11 container with explicit definitions and execution-local scoped services. */
final class Container implements ContainerInterface
{
    /** @var array<string, Definition> */
    private array $definitions = [];

    /** @var array<string, string> */
    private array $aliases = [];

    /** @var array<string, mixed> */
    private array $singletons = [];

    /** @var array<string, int> singleton ID => non-retaining Fiber identity (0 for main execution) */
    private array $creatingSingletons = [];

    /** @var WeakMap<object, int> */
    private WeakMap $fiberIds;

    private int $nextFiberId = 0;

    /** @var WeakMap<object, list<string>> */
    private WeakMap $fiberResolutionStacks;

    /** @var list<string> */
    private array $mainResolutionStack = [];

    private ScopeManager $scopes;
    private bool $frozen = false;
    private bool $closed = false;

    public function __construct(?ScopeManager $scopes = null)
    {
        $this->scopes = $scopes ?? new ScopeManager();
        $this->fiberResolutionStacks = new WeakMap();
        $this->fiberIds = new WeakMap();
    }

    /**
     * Explicitly register a class and its lifetime.
     * @param array<string, mixed> $parameters
     */
    public function bind(
        string $id,
        ?string $implementation = null,
        Lifetime $lifetime = Lifetime::TRANSIENT,
        array $parameters = [],
    ): self {
        $className = $implementation ?? $id;
        $this->validateImplementation($id, $className);

        return $this->register(Definition::autowired($id, $className, $lifetime, $parameters));
    }

    /** Register an explicitly supplied factory. It receives this container and its parameter map. */
    public function factory(string $id, \Closure $factory, Lifetime $lifetime = Lifetime::TRANSIENT): self
    {
        return $this->register(Definition::factory($id, $factory, $lifetime));
    }

    /** Register an already-created value as a singleton. */
    public function instance(string $id, mixed $instance): self
    {
        return $this->register(Definition::instance($id, $instance));
    }

    /** Resolve one alias to an existing or later-registered entry. */
    public function alias(string $alias, string $target): self
    {
        $this->assertMutable();
        $this->assertId($alias);
        $this->assertId($target);
        if (isset($this->definitions[$alias]) || isset($this->aliases[$alias])) {
            throw new InvalidDefinitionException("The entry '{$alias}' is already registered.");
        }

        $cursor = $target;
        $visited = [$alias => true];
        while (isset($this->aliases[$cursor])) {
            if (isset($visited[$cursor])) {
                throw new AliasCycleException("The alias '{$alias}' would create a cycle.");
            }
            $visited[$cursor] = true;
            $cursor = $this->aliases[$cursor];
        }
        if ($cursor === $alias) {
            throw new AliasCycleException("The alias '{$alias}' would create a cycle.");
        }

        $this->aliases[$alias] = $target;
        return $this;
    }

    /** Register a class for explicit autowiring without resolving arbitrary top-level IDs. */
    /** @param array<string, mixed> $parameters */
    public function autowire(string $className, Lifetime $lifetime = Lifetime::TRANSIENT, array $parameters = []): self
    {
        $this->validateImplementation($className, $className);
        return $this->register(Definition::autowired($className, $className, $lifetime, $parameters));
    }

    /**
     * Replace an entry while configuration is open. Replacing a resolved entry is rejected because
     * existing references cannot be safely updated.
     */
    public function replace(Definition $definition): self
    {
        $this->assertMutable();
        if ($definition->kind === 'class' && $definition->className !== null) {
            $this->validateImplementation($definition->id, $definition->className);
        }
        if (array_key_exists($definition->id, $this->singletons)) {
            throw new InvalidDefinitionException("The entry '{$definition->id}' has already been resolved.");
        }
        if (isset($this->aliases[$definition->id])) {
            throw new InvalidDefinitionException("The entry '{$definition->id}' is already an alias.");
        }
        $this->assertId($definition->id);
        $this->definitions[$definition->id] = $definition;
        if ($definition->kind === 'instance') {
            $this->singletons[$definition->id] = $definition->instance;
        }
        return $this;
    }

    public function has(string $id): bool
    {
        $resolved = $this->followAlias($id);
        return isset($this->definitions[$resolved]);
    }

    public function get(string $id): mixed
    {
        if ($this->closed) {
            throw new ContainerException('The container has been closed.');
        }
        $resolvedId = $this->followAlias($id);
        $definition = $this->definitions[$resolvedId] ?? null;
        if ($definition === null) {
            throw new NotFoundException("No entry is registered for '{$id}'.");
        }

        return $this->resolveDefinition($definition);
    }

    /** @param callable(ExecutionScope): mixed $operation */
    public function runInScope(WorkUnitType $type, callable $operation, string $label = ''): mixed
    {
        if ($this->closed) {
            throw new ContainerException('The container has been closed.');
        }
        return $this->scopes->run($type, $operation, $label);
    }

    /**
     * Close every execution scope owned by a suspended Fiber without relying on its destruction.
     * The Fiber is not terminated; its caller must not resume work that expects an active scope.
     */
    /** @param Fiber<mixed, mixed, mixed, mixed> $fiber */
    public function closeFiberScopes(Fiber $fiber): void
    {
        $this->scopes->closeFiberScopes($fiber);
    }

    public function currentScope(): ?ExecutionScope
    {
        return $this->scopes->current();
    }

    public function activeScopeCount(): int
    {
        return $this->scopes->activeCount();
    }

    /** Prevent further definition or alias changes. */
    public function freeze(): void
    {
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    /** @return array<string, array{kind: string, lifetime: string, target: ?string, parameter_names: list<string>}> */
    public function inspect(): array
    {
        $result = [];
        foreach ($this->definitions as $id => $definition) {
            $result[$id] = [
                'kind' => $definition->kind,
                'lifetime' => $definition->lifetime->value,
                'target' => $definition->className,
                'parameter_names' => array_keys($definition->parameters),
            ];
        }
        foreach ($this->aliases as $alias => $target) {
            $result[$alias] = ['kind' => 'alias', 'lifetime' => 'alias', 'target' => $target, 'parameter_names' => []];
        }
        ksort($result);
        return $result;
    }

    /** Close singleton resources. Active execution scopes must finish first. */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }
        if ($this->scopes->activeCount() > 0) {
            throw new ContainerException('The container cannot close while execution scopes are active.');
        }

        $this->scopes->closeAll();
        $failures = [];
        foreach (array_reverse($this->singletons, true) as $service) {
            if ($service instanceof DisposableInterface) {
                try {
                    $service->close();
                } catch (Throwable $failure) {
                    $failures[] = $failure;
                }
            }
        }
        $this->singletons = [];
        $this->closed = true;
        if ($failures !== []) {
            throw new ContainerException('One or more singleton services failed to close.', 0, $failures[0]);
        }
    }

    /** Definitions and live services may contain secrets or resources. */
    public function __serialize(): array
    {
        throw new SensitiveDataSerializationException('Container state cannot be serialized.');
    }

    private function register(Definition $definition): self
    {
        $this->assertMutable();
        $this->assertId($definition->id);
        if (isset($this->definitions[$definition->id]) || isset($this->aliases[$definition->id])) {
            throw new InvalidDefinitionException("The entry '{$definition->id}' is already registered.");
        }
        $this->definitions[$definition->id] = $definition;
        if ($definition->kind === 'instance') {
            $this->singletons[$definition->id] = $definition->instance;
        }
        return $this;
    }

    private function resolveDefinition(Definition $definition): mixed
    {
        $id = $definition->id;
        if ($definition->kind === 'instance') {
            return $definition->instance;
        }
        if ($definition->lifetime === Lifetime::SINGLETON && array_key_exists($id, $this->singletons)) {
            return $this->singletons[$id];
        }

        $scope = null;
        if ($definition->lifetime === Lifetime::SCOPED) {
            $scope = $this->scopes->current();
            if ($scope === null) {
                throw new ScopeNotActiveException("The scoped entry '{$id}' requires an active execution scope.");
            }
            $this->assertScopedResolutionAllowed($id);
            if ($scope->has($id)) {
                return $scope->get($id);
            }
        }

        try {
            $instance = $this->withResolution($id, function () use ($definition, $id): mixed {
                $buildingSingleton = $definition->lifetime === Lifetime::SINGLETON;
                if ($buildingSingleton) {
                    if (array_key_exists($id, $this->creatingSingletons)) {
                        throw new ConcurrentResolutionException("The singleton entry '{$id}' is already being created in another Fiber.");
                    }
                    $this->creatingSingletons[$id] = $this->currentFiberId();
                }

                try {
                    if ($definition->kind === 'factory') {
                        if ($definition->factory === null) {
                            throw new InvalidDefinitionException("The factory for '{$definition->id}' is missing.");
                        }
                        return ($definition->factory)($this, $definition->parameters);
                    }
                    if ($definition->kind === 'class' && $definition->className !== null) {
                        return $this->instantiateClass($definition->className, $definition->parameters);
                    }
                    throw new InvalidDefinitionException("The entry '{$definition->id}' has an invalid definition.");
                } finally {
                    if ($buildingSingleton) {
                        unset($this->creatingSingletons[$id]);
                    }
                }
            });
        } catch (NotFoundExceptionInterface $failure) {
            throw new ContainerException("The registered entry '{$id}' failed while resolving a dependency.", 0, $failure);
        } catch (ContainerException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            throw new ContainerException("Failed to resolve entry '{$id}'.", 0, $failure);
        }

        if ($definition->lifetime === Lifetime::SINGLETON) {
            $this->singletons[$id] = $instance;
        } elseif ($definition->lifetime === Lifetime::SCOPED) {
            $scope->store($id, $instance);
            if ($instance instanceof DisposableInterface) {
                $scope->defer(static fn () => $instance->close());
            }
        }

        return $instance;
    }

    /** @param array<string, mixed> $parameters */
    private function instantiateClass(string $className, array $parameters): object
    {
        if (!class_exists($className)) {
            throw new UnresolvableClassException("The class '{$className}' does not exist or is not loadable.");
        }

        $instance = $this->withResolution('class:' . $className, function () use ($className, $parameters): mixed {
            $reflection = new ReflectionClass($className);
            if (!$reflection->isInstantiable()) {
                throw new UnresolvableClassException("The class '{$className}' is not instantiable.");
            }

            $constructor = $reflection->getConstructor();
            if ($constructor === null) {
                return $reflection->newInstance();
            }

            $arguments = [];
            foreach ($constructor->getParameters() as $parameter) {
                foreach ($this->argumentsFor($parameter, $parameters) as $argument) {
                    $arguments[] = $argument;
                }
            }

            try {
                return $reflection->newInstanceArgs($arguments);
            } catch (Throwable $failure) {
                throw new ContainerException("Constructor arguments for '{$className}' are invalid.", 0, $failure);
            }
        });
        if (!is_object($instance)) {
            throw new UnresolvableClassException("The class '{$className}' did not produce an object.");
        }
        return $instance;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return list<mixed>
     */
    private function argumentsFor(ReflectionParameter $parameter, array $parameters): array
    {
        $name = $parameter->getName();
        if (array_key_exists($name, $parameters)) {
            $value = $parameters[$name];
            if ($parameter->isVariadic()) {
                if (!is_array($value) || !array_is_list($value)) {
                    throw new UnresolvableParameterException("The variadic parameter '{$name}' requires a list of explicit values.");
                }
                return $value;
            }
            return [$value];
        }

        if ($parameter->isVariadic()) {
            return [];
        }

        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $className = $type->getName();
            if ($this->has($className)) {
                return [$this->get($className)];
            }
            if (interface_exists($className)) {
                if ($parameter->isDefaultValueAvailable()) {
                    return [$parameter->getDefaultValue()];
                }
                throw new UnboundInterfaceException("No implementation is registered for '{$className}'.");
            }
            if (class_exists($className)) {
                if (!(new ReflectionClass($className))->isInstantiable() && $parameter->isDefaultValueAvailable()) {
                    return [$parameter->getDefaultValue()];
                }
                return [$this->instantiateClass($className, [])];
            }
        } elseif ($type instanceof ReflectionUnionType) {
            $candidates = [];
            foreach ($type->getTypes() as $candidate) {
                if ($candidate instanceof ReflectionNamedType && !$candidate->isBuiltin()) {
                    $className = $candidate->getName();
                    if ($this->has($className) || (class_exists($className) && (new ReflectionClass($className))->isInstantiable())) {
                        $candidates[] = $className;
                    }
                }
            }
            $candidates = array_values(array_unique($candidates));
            if (count($candidates) > 1) {
                throw new AmbiguousDependencyException("The union parameter '{$name}' has more than one resolvable class.");
            }
            if (count($candidates) === 1) {
                $candidate = $candidates[0];
                if ($this->has($candidate)) {
                    return [$this->get($candidate)];
                }
                return [$this->instantiateClass($candidate, [])];
            }
        } elseif ($type instanceof ReflectionIntersectionType) {
            if ($parameter->isDefaultValueAvailable()) {
                return [$parameter->getDefaultValue()];
            }
            throw new AmbiguousDependencyException("The intersection parameter '{$name}' needs an explicit value or binding.");
        }

        if ($parameter->isDefaultValueAvailable()) {
            return [$parameter->getDefaultValue()];
        }

        throw new UnresolvableParameterException("The required constructor parameter '{$name}' has no explicit value or resolvable service.");
    }

    private function withResolution(string $key, callable $operation): mixed
    {
        $stack = $this->resolutionStack();
        if (in_array($key, $stack, true)) {
            $cycle = [...$stack, $key];
            throw new CircularDependencyException('Circular dependency detected: ' . implode(' -> ', $cycle));
        }

        $stack[] = $key;
        $this->setResolutionStack($stack);
        try {
            return $operation();
        } finally {
            array_pop($stack);
            $this->setResolutionStack($stack);
        }
    }

    private function assertScopedResolutionAllowed(string $scopedId): void
    {
        $currentFiberId = $this->currentFiberId();
        $buildingSingletons = [];
        foreach ($this->creatingSingletons as $id => $ownerFiberId) {
            if ($ownerFiberId === $currentFiberId) {
                $buildingSingletons[] = $id;
            }
        }
        if ($buildingSingletons !== []) {
            throw new CaptiveDependencyException(
                "The scoped entry '{$scopedId}' cannot be resolved while singleton(s) "
                . implode(', ', $buildingSingletons) . ' are being constructed in this Fiber.',
            );
        }
    }

    private function currentFiberId(): int
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            return 0;
        }
        if (!isset($this->fiberIds[$fiber])) {
            $fiberId = $this->nextFiberId + 1;
            $this->nextFiberId = $fiberId;
            $this->fiberIds[$fiber] = $fiberId;
        }

        return $this->fiberIds[$fiber];
    }

    /** @return list<string> */
    private function resolutionStack(): array
    {
        $fiber = Fiber::getCurrent();
        return $fiber === null ? $this->mainResolutionStack : ($this->fiberResolutionStacks[$fiber] ?? []);
    }

    /** @param list<string> $stack */
    private function setResolutionStack(array $stack): void
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $this->mainResolutionStack = $stack;
            return;
        }
        $this->fiberResolutionStacks[$fiber] = $stack;
    }

    private function followAlias(string $id): string
    {
        $cursor = $id;
        $visited = [];
        while (isset($this->aliases[$cursor])) {
            if (isset($visited[$cursor])) {
                throw new AliasCycleException("The alias chain for '{$id}' contains a cycle.");
            }
            $visited[$cursor] = true;
            $cursor = $this->aliases[$cursor];
        }
        return $cursor;
    }

    private function validateImplementation(string $id, string $implementation): void
    {
        $this->assertId($id);
        if (!class_exists($implementation)) {
            throw new InvalidDefinitionException("The implementation '{$implementation}' is not a loadable class.");
        }
        $class = new ReflectionClass($implementation);
        if (!$class->isInstantiable()) {
            throw new InvalidDefinitionException("The implementation '{$implementation}' is not instantiable.");
        }
        if (interface_exists($id) && !is_a($implementation, $id, true)) {
            throw new InvalidDefinitionException("The implementation '{$implementation}' does not implement '{$id}'.");
        }
        if (class_exists($id) && !interface_exists($id) && !is_a($implementation, $id, true)) {
            throw new InvalidDefinitionException("The implementation '{$implementation}' is not compatible with '{$id}'.");
        }
    }

    private function assertId(string $id): void
    {
        if ($id === '') {
            throw new InvalidDefinitionException('Container entry IDs must not be empty.');
        }
    }

    private function assertMutable(): void
    {
        if ($this->closed) {
            throw new ContainerException('The container has been closed.');
        }
        if ($this->frozen) {
            throw new ContainerFrozenException('Container definitions are frozen after bootstrap.');
        }
    }
}

<?php

declare(strict_types=1);

namespace GouveaTech\Core\Tests\Container;

use Fiber;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Definition;
use GouveaTech\Core\Container\DisposableInterface;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Exception\AliasCycleException;
use GouveaTech\Core\Exception\AmbiguousDependencyException;
use GouveaTech\Core\Exception\CaptiveDependencyException;
use GouveaTech\Core\Exception\CircularDependencyException;
use GouveaTech\Core\Exception\ConcurrentResolutionException;
use GouveaTech\Core\Exception\ContainerException;
use GouveaTech\Core\Exception\ContainerFrozenException;
use GouveaTech\Core\Exception\InvalidDefinitionException;
use GouveaTech\Core\Exception\ScopeNotActiveException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;
use GouveaTech\Core\Exception\UnboundInterfaceException;
use GouveaTech\Core\Exception\UnresolvableParameterException;
use GouveaTech\Core\Lifecycle\WorkUnitType;

interface ClockContract
{
    public function now(): int;
}

interface OtherContract
{
}

final class OtherService implements OtherContract
{
}

interface MissingContract
{
}

interface OptionalContract
{
}

final class OptionalContractImplementation implements OptionalContract
{
}

enum OptionalColor
{
    case Red;
}

abstract class OptionalBase
{
}

final class OptionalInterfaceConsumer
{
    public function __construct(public readonly ?OptionalContract $service = null)
    {
    }
}

final class OptionalEnumConsumer
{
    public function __construct(public readonly OptionalColor $color = OptionalColor::Red)
    {
    }
}

final class OptionalAbstractConsumer
{
    public function __construct(public readonly ?OptionalBase $service = null)
    {
    }
}

final class OptionalScalarConsumer
{
    public function __construct(public readonly string $label = 'default-label')
    {
    }
}

final class CapturedScopedValue
{
    public function __construct(public string $tenant = '')
    {
    }
}

final class CapturedScopedConsumer
{
    public function __construct(public readonly CapturedScopedValue $value)
    {
    }
}

final class TransientCapturedScopedConsumer
{
    public function __construct(public readonly CapturedScopedValue $value)
    {
    }
}

final class SingletonViaTransientCapture
{
    public function __construct(public readonly TransientCapturedScopedConsumer $inner)
    {
    }
}

final class FixedClock implements ClockContract
{
    public function now(): int
    {
        return 123;
    }
}

final class ClockConsumer
{
    public function __construct(public readonly ClockContract $clock)
    {
    }
}

final class ScalarConsumer
{
    public function __construct(public readonly string $endpoint, public readonly int $timeout = 30)
    {
    }
}

final class RequiredScalarConsumer
{
    public function __construct(public readonly string $token)
    {
    }
}

final class MissingContractConsumer
{
    public function __construct(public readonly MissingContract $missing)
    {
    }
}

final class CycleFirst
{
    public function __construct(public readonly CycleSecond $second)
    {
    }
}

final class CycleSecond
{
    public function __construct(public readonly CycleFirst $first)
    {
    }
}

final class UnionConsumer
{
    public function __construct(public readonly ClockContract|OtherContract $service)
    {
    }
}

final class ScopedValue
{
}

final class TestResource implements DisposableInterface
{
    public bool $closed = false;
    public int $closeCount = 0;

    public function close(): void
    {
        $this->closed = true;
        ++$this->closeCount;
    }
}

final class ContainerTest extends TestCase
{
    public function testPsr11BindingAndNotFoundContract(): void
    {
        $container = new Container();
        $container->bind(ClockContract::class, FixedClock::class, Lifetime::SINGLETON);

        self::assertInstanceOf(ContainerInterface::class, $container);
        self::assertTrue($container->has(ClockContract::class));
        self::assertSame(123, $container->get(ClockContract::class)->now());
        self::assertFalse($container->has('unregistered-input'));
        self::assertFalse($container->has(\stdClass::class));
        try {
            $container->get('unregistered-input');
            self::fail('Unknown IDs must throw a PSR-11 not-found exception.');
        } catch (NotFoundExceptionInterface) {
            self::assertTrue(true);
        }
    }

    public function testOptionalObjectDefaultsAndExplicitBindingsAreHonoured(): void
    {
        $container = new Container();
        $container->autowire(OptionalInterfaceConsumer::class);
        $container->autowire(OptionalEnumConsumer::class);
        $container->autowire(OptionalAbstractConsumer::class);
        $container->autowire(OptionalScalarConsumer::class);

        self::assertNull($container->get(OptionalInterfaceConsumer::class)->service);
        self::assertSame(OptionalColor::Red, $container->get(OptionalEnumConsumer::class)->color);
        self::assertNull($container->get(OptionalAbstractConsumer::class)->service);
        self::assertSame('default-label', $container->get(OptionalScalarConsumer::class)->label);

        $container->bind(OptionalContract::class, OptionalContractImplementation::class);
        self::assertInstanceOf(OptionalContractImplementation::class, $container->get(OptionalInterfaceConsumer::class)->service);
    }

    public function testOptionalDefaultsDoNotHideRegisteredFactoryFailures(): void
    {
        $container = new Container();
        $container->factory(OptionalContract::class, static function (): OptionalContract {
            throw new \RuntimeException('synthetic factory failure');
        });
        $container->autowire(OptionalInterfaceConsumer::class);

        try {
            $container->get(OptionalInterfaceConsumer::class);
            self::fail('A failing registered factory must not be replaced with the optional default.');
        } catch (ContainerException $failure) {
            self::assertSame('synthetic factory failure', $failure->getPrevious()?->getMessage());
        }
    }

    public function testSingletonCannotCaptureScopedDependenciesDirectlyOrThroughTransients(): void
    {
        $direct = new Container();
        $direct->bind(CapturedScopedValue::class, lifetime: Lifetime::SCOPED);
        $direct->bind(CapturedScopedConsumer::class, lifetime: Lifetime::SINGLETON);
        try {
            $direct->runInScope(WorkUnitType::JOB, fn () => $direct->get(CapturedScopedConsumer::class));
            self::fail('A singleton must not retain a direct scoped dependency.');
        } catch (CaptiveDependencyException) {
            self::assertSame(0, $direct->activeScopeCount());
        }

        $indirect = new Container();
        $indirect->bind(CapturedScopedValue::class, lifetime: Lifetime::SCOPED);
        $indirect->bind(TransientCapturedScopedConsumer::class);
        $indirect->bind(SingletonViaTransientCapture::class, lifetime: Lifetime::SINGLETON);
        $this->expectException(CaptiveDependencyException::class);
        $indirect->runInScope(WorkUnitType::JOB, fn () => $indirect->get(SingletonViaTransientCapture::class));
    }

    public function testSingletonFactoryCannotCaptureScopedDependencyThroughAliasAndNestedResolution(): void
    {
        $container = new Container();
        $container->bind(CapturedScopedValue::class, lifetime: Lifetime::SCOPED);
        $container->alias('context.alias', CapturedScopedValue::class);
        $container->factory('transient.context', static fn (Container $c): CapturedScopedValue => $c->get('context.alias'));
        $container->factory(
            'singleton.repository',
            static fn (Container $c): CapturedScopedValue => $c->get('transient.context'),
            Lifetime::SINGLETON,
        );

        $this->expectException(CaptiveDependencyException::class);
        $container->runInScope(WorkUnitType::JOB, fn () => $container->get('singleton.repository'));
    }

    public function testCaptiveFailureDoesNotPoisonPersistentWorkerOrOtherFibers(): void
    {
        $container = new Container();
        $container->bind(CapturedScopedValue::class, lifetime: Lifetime::SCOPED);
        $attempts = 0;
        $container->factory('tenant.repository', static function (Container $c) use (&$attempts): CapturedScopedValue {
            ++$attempts;
            return $c->get(CapturedScopedValue::class);
        }, Lifetime::SINGLETON);

        foreach (['tenant-A', 'tenant-B'] as $tenant) {
            try {
                $container->runInScope(WorkUnitType::JOB, function () use ($container, $tenant): void {
                    $container->get(CapturedScopedValue::class)->tenant = $tenant;
                    $container->get('tenant.repository');
                });
                self::fail('Each worker iteration must reject the captive dependency.');
            } catch (CaptiveDependencyException) {
                self::assertSame(0, $container->activeScopeCount());
            }
        }
        self::assertSame(2, $attempts);

        $fiberResults = [];
        foreach (['fiber-A', 'fiber-B'] as $tenant) {
            $fiber = new Fiber(function () use ($container, $tenant): array {
                return $container->runInScope(WorkUnitType::FIBER, function () use ($container, $tenant): array {
                    $value = $container->get(CapturedScopedValue::class);
                    $value->tenant = $tenant;
                    try {
                        $container->get('tenant.repository');
                    } catch (CaptiveDependencyException) {
                        return [$value->tenant, $container->activeScopeCount()];
                    }
                    return ['unexpected', -1];
                });
            });
            $fiber->start();
            $fiberResults[] = $fiber->getReturn();
        }
        self::assertSame([['fiber-A', 1], ['fiber-B', 1]], $fiberResults);
        self::assertSame(0, $container->activeScopeCount());

        $container->factory('safe.singleton', static fn (): \stdClass => new \stdClass(), Lifetime::SINGLETON);
        $safeSingleton = $container->get('safe.singleton');
        self::assertSame($safeSingleton, $container->get('safe.singleton'));
        self::assertSame($safeSingleton, $container->get('safe.singleton'));
    }

    public function testInterleavedFibersKeepIndependentScopesDuringSingletonConstruction(): void
    {
        $container = new Container();
        $container->bind(CapturedScopedValue::class, lifetime: Lifetime::SCOPED);
        $container->factory('suspended.singleton', static function (Container $c): CapturedScopedValue {
            Fiber::suspend();
            return $c->get(CapturedScopedValue::class);
        }, Lifetime::SINGLETON);

        $fiberA = new Fiber(function () use ($container): array {
            return $container->runInScope(WorkUnitType::FIBER, function () use ($container): array {
                $value = $container->get(CapturedScopedValue::class);
                $value->tenant = 'tenant-A';
                try {
                    $container->get('suspended.singleton');
                } catch (CaptiveDependencyException $failure) {
                    return [$value->tenant, $failure];
                }
                return ['unexpected', null];
            });
        });
        $fiberA->start();

        $fiberB = new Fiber(function () use ($container): string {
            return $container->runInScope(WorkUnitType::FIBER, function () use ($container): string {
                $value = $container->get(CapturedScopedValue::class);
                $value->tenant = 'tenant-B';
                Fiber::suspend();
                return $container->get(CapturedScopedValue::class)->tenant;
            });
        });
        $fiberB->start();
        $fiberB->resume();
        $fiberA->resume();
        $resultA = $fiberA->getReturn();

        self::assertSame('tenant-B', $fiberB->getReturn());
        self::assertSame('tenant-A', $resultA[0]);
        self::assertInstanceOf(CaptiveDependencyException::class, $resultA[1]);
        self::assertSame(0, $container->activeScopeCount());
    }

    public function testSingletonCyclesAndCrossFiberConcurrentResolutionHaveDistinctErrors(): void
    {
        $directCycle = new Container();
        $directCycle->factory('self.cycle', static fn (Container $c): mixed => $c->get('self.cycle'), Lifetime::SINGLETON);
        try {
            $directCycle->get('self.cycle');
            self::fail('A direct singleton cycle must be reported as circular.');
        } catch (CircularDependencyException) {
            self::assertTrue(true);
        }

        $cyclic = new Container();
        $cyclic->bind(CycleFirst::class, lifetime: Lifetime::SINGLETON);
        $cyclic->bind(CycleSecond::class, lifetime: Lifetime::SINGLETON);
        try {
            $cyclic->get(CycleFirst::class);
            self::fail('A singleton cycle must be reported as circular.');
        } catch (CircularDependencyException) {
            self::assertTrue(true);
        }

        $container = new Container();
        $container->bind(ScopedValue::class, lifetime: Lifetime::SCOPED);
        $container->factory('slow.singleton', static function (): \stdClass {
            Fiber::suspend();
            return new \stdClass();
        }, Lifetime::SINGLETON);
        $builder = new Fiber(fn (): mixed => $container->get('slow.singleton'));
        $builder->start();

        $scopedFiber = new Fiber(fn (): ScopedValue => $container->runInScope(
            WorkUnitType::FIBER,
            fn (): ScopedValue => $container->get(ScopedValue::class),
        ));
        $scopedFiber->start();
        self::assertInstanceOf(ScopedValue::class, $scopedFiber->getReturn());

        $contender = new Fiber(function () use ($container): ?\Throwable {
            try {
                $container->get('slow.singleton');
            } catch (\Throwable $failure) {
                return $failure;
            }
            return null;
        });
        $contender->start();
        self::assertInstanceOf(ConcurrentResolutionException::class, $contender->getReturn());

        $builder->resume();
        self::assertSame($builder->getReturn(), $container->get('slow.singleton'));
    }

    public function testAbandonedFiberReleasesSingletonConstructionAndDoesNotCachePartialValue(): void
    {
        $container = new Container();
        $factoryCalls = 0;
        $container->factory('pool', static function () use (&$factoryCalls): \stdClass {
            ++$factoryCalls;
            if (Fiber::getCurrent() !== null) {
                Fiber::suspend();
            }
            return new \stdClass();
        }, Lifetime::SINGLETON);

        $fiber = new Fiber(static fn (): mixed => $container->get('pool'));
        $fiber->start();
        self::assertSame(1, $factoryCalls);
        unset($fiber);

        $pool = $container->get('pool');
        self::assertInstanceOf(\stdClass::class, $pool);
        self::assertSame(2, $factoryCalls, 'The abandoned construction must not cache its unfinished result.');
        self::assertSame($pool, $container->get('pool'));
    }

    public function testRegisteredEntryCannotLeakNotFoundExceptionFromFactory(): void
    {
        $container = new Container();
        $factoryCalls = 0;
        $container->factory('service', static function (Container $c) use (&$factoryCalls): mixed {
            ++$factoryCalls;
            return $c->get('missing.dependency');
        });

        self::assertTrue($container->has('service'));
        self::assertSame(0, $factoryCalls, 'has() must not invoke a factory.');
        try {
            $container->get('service');
            self::fail('A registered ID must not throw a PSR-11 not-found exception from a dependency.');
        } catch (ContainerException $failure) {
            self::assertNotInstanceOf(NotFoundExceptionInterface::class, $failure);
            self::assertInstanceOf(NotFoundExceptionInterface::class, $failure->getPrevious());
        }
    }

    public function testReplacementInstanceIsDisposedAtContainerClose(): void
    {
        $container = new Container();
        $container->factory('resource', static fn (): \stdClass => new \stdClass());
        $resource = new TestResource();
        $container->replace(Definition::instance('resource', $resource));
        self::assertSame($resource, $container->get('resource'));

        $container->close();
        self::assertTrue($resource->closed);
        self::assertSame(1, $resource->closeCount);
    }

    public function testFactoriesAliasesAndSingletonTransientLifetimes(): void
    {
        $container = new Container();
        $count = 0;
        $container->factory('transient', static function () use (&$count): object {
            ++$count;
            return new \stdClass();
        });
        $container->factory('singleton', static function () use (&$count): object {
            ++$count;
            return new \stdClass();
        }, Lifetime::SINGLETON);
        $container->alias('shared', 'singleton');

        self::assertNotSame($container->get('transient'), $container->get('transient'));
        self::assertSame($container->get('singleton'), $container->get('shared'));
        self::assertSame(3, $count);
        self::assertSame('singleton', $container->inspect()['shared']['target']);
    }

    public function testInstanceAndDefinitionInspectionDoNotExposeValues(): void
    {
        $container = new Container();
        $container->bind(ScalarConsumer::class, parameters: ['endpoint' => 'https://example.test', 'timeout' => 60]);
        $container->instance('secret', 'synthetic-secret-value');

        self::assertSame('https://example.test', $container->get(ScalarConsumer::class)->endpoint);
        self::assertSame(['endpoint', 'timeout'], $container->inspect()[ScalarConsumer::class]['parameter_names']);
        self::assertStringNotContainsString('synthetic-secret-value', serialize($container->inspect()));
        self::assertSame('synthetic-secret-value', $container->get('secret'));
    }

    public function testReplacementIsExplicitAndUnavailableAfterFreeze(): void
    {
        $container = new Container();
        $container->factory('mutable', static fn (): string => 'first');
        $container->replace(Definition::factory('mutable', static fn (): string => 'second', Lifetime::TRANSIENT));
        self::assertSame('second', $container->get('mutable'));
        $container->freeze();
        $this->expectException(ContainerFrozenException::class);
        $container->replace(Definition::factory('mutable', static fn (): string => 'third', Lifetime::TRANSIENT));
    }

    public function testReplacementOfResolvedSingletonIsRejected(): void
    {
        $container = new Container();
        $container->factory('resolved', static fn (): object => new \stdClass(), Lifetime::SINGLETON);
        $container->get('resolved');
        $this->expectException(InvalidDefinitionException::class);
        $container->replace(Definition::factory('resolved', static fn (): object => new \stdClass(), Lifetime::SINGLETON));
    }

    public function testAutowiringResolvesConstructorDependenciesAndExplicitScalars(): void
    {
        $container = new Container();
        $container->bind(ClockContract::class, FixedClock::class, Lifetime::SINGLETON);
        $container->autowire(ClockConsumer::class);
        $container->bind(ScalarConsumer::class, parameters: ['endpoint' => 'https://service.example.test']);

        self::assertSame(123, $container->get(ClockConsumer::class)->clock->now());
        $scalar = $container->get(ScalarConsumer::class);
        self::assertSame('https://service.example.test', $scalar->endpoint);
        self::assertSame(30, $scalar->timeout);
    }

    public function testUnconfiguredScalarAndUnboundInterfaceFailClearly(): void
    {
        $container = new Container();
        $container->autowire(RequiredScalarConsumer::class);
        $container->autowire(MissingContractConsumer::class);

        try {
            $container->get(RequiredScalarConsumer::class);
            self::fail('Required scalar values must be explicit.');
        } catch (UnresolvableParameterException) {
            self::assertTrue(true);
        }
        $this->expectException(UnboundInterfaceException::class);
        $container->get(MissingContractConsumer::class);
    }

    public function testCircularDependencyAndAmbiguousUnionAreRejected(): void
    {
        $container = new Container();
        $container->autowire(CycleFirst::class);
        try {
            $container->get(CycleFirst::class);
            self::fail('Circular constructor dependencies must be rejected.');
        } catch (CircularDependencyException) {
            self::assertTrue(true);
        }

        $container->bind(ClockContract::class, FixedClock::class);
        $container->bind(OtherContract::class, OtherService::class);
        $container->autowire(UnionConsumer::class);
        $this->expectException(AmbiguousDependencyException::class);
        $container->get(UnionConsumer::class);
    }

    public function testInvalidInterfaceImplementationAndAliasCycleAreRejected(): void
    {
        $container = new Container();
        try {
            $container->bind(ClockContract::class, \stdClass::class);
            self::fail('An incompatible implementation must be rejected.');
        } catch (InvalidDefinitionException) {
            self::assertTrue(true);
        }
        $container->alias('a', 'b');
        $this->expectException(AliasCycleException::class);
        $container->alias('b', 'a');
    }

    public function testScopedInstancesAreIsolatedAcrossUnitsAndNestedScopes(): void
    {
        $container = new Container();
        $container->bind(ScopedValue::class, lifetime: Lifetime::SCOPED);
        $first = $container->runInScope(WorkUnitType::JOB, function () use ($container): ScopedValue {
            $outer = $container->get(ScopedValue::class);
            self::assertSame($outer, $container->get(ScopedValue::class));
            $inner = $container->runInScope(WorkUnitType::CUSTOM, fn (): ScopedValue => $container->get(ScopedValue::class));
            self::assertNotSame($outer, $inner);
            return $outer;
        });
        $second = $container->runInScope(WorkUnitType::JOB, fn (): ScopedValue => $container->get(ScopedValue::class));

        self::assertNotSame($first, $second);
        $this->expectException(ScopeNotActiveException::class);
        $container->get(ScopedValue::class);
    }

    public function testScopeCleanupRunsInReverseOrderAfterSuccessAndFailure(): void
    {
        $container = new Container();
        $events = [];
        $activeDuringCleanup = null;
        $scopeUnderTest = null;
        $container->runInScope(WorkUnitType::TEST, function ($scope) use (&$events, &$activeDuringCleanup, &$scopeUnderTest, $container): void {
            $scopeUnderTest = $scope;
            $scope->defer(static function () use (&$events): void { $events[] = 'first'; });
            $scope->defer(static function () use (&$events): void { $events[] = 'second'; });
            $scope->defer(function () use (&$activeDuringCleanup, $container): void {
                $activeDuringCleanup = $container->currentScope();
            });
        });
        self::assertSame(['second', 'first'], $events);
        self::assertSame($scopeUnderTest, $activeDuringCleanup);

        try {
            $container->runInScope(WorkUnitType::TEST, function ($scope) use (&$events): void {
                $scope->defer(static function () use (&$events): void { $events[] = 'after-failure'; });
                throw new \LogicException('synthetic failure');
            });
            self::fail('The operation failure must be rethrown.');
        } catch (\LogicException $failure) {
            self::assertSame('synthetic failure', $failure->getMessage());
        }
        self::assertSame('after-failure', $events[2]);
    }

    public function testScopedDisposableClosesAndFibersDoNotInheritScopes(): void
    {
        $container = new Container();
        $container->bind(TestResource::class, lifetime: Lifetime::SCOPED);
        $resource = null;
        $container->runInScope(WorkUnitType::WORKER, function () use ($container, &$resource): void {
            $resource = $container->get(TestResource::class);
            $fiber = new Fiber(function () use ($container): void {
                $container->runInScope(WorkUnitType::FIBER, fn () => $container->get(TestResource::class));
            });
            $fiber->start();
        });

        self::assertTrue($resource->closed);
        self::assertSame(0, $container->activeScopeCount());
        $this->expectException(ScopeNotActiveException::class);
        $container->get(TestResource::class);
    }

    public function testSingletonDisposableClosesExactlyWhenContainerShutsDown(): void
    {
        $container = new Container();
        $resource = new TestResource();
        $container->instance('resource', $resource);
        $container->close();
        $container->close();

        self::assertTrue($resource->closed);
    }

    public function testContainerAndDefinitionsRefuseSerialization(): void
    {
        $container = new Container();
        $container->instance('api.key', 'synthetic-secret-value');
        $definition = Definition::factory('api.key', static fn (): string => 'synthetic-secret-value', Lifetime::SINGLETON);

        foreach ([$container, $definition] as $sensitiveState) {
            try {
                serialize($sensitiveState);
                self::fail('Container runtime state must not be serialized.');
            } catch (SensitiveDataSerializationException $failure) {
                self::assertStringNotContainsString('synthetic-secret-value', $failure->getMessage());
            }
        }
    }
}

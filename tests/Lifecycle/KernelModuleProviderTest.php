<?php

declare(strict_types=1);

namespace GouveaTech\Core\Tests\Lifecycle;

use Closure;
use Fiber;
use PHPUnit\Framework\TestCase;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\DisposableInterface;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Exception\DuplicateModuleException;
use GouveaTech\Core\Exception\DuplicateProviderException;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use GouveaTech\Core\Exception\MissingModuleDependencyException;
use GouveaTech\Core\Exception\ModuleCycleException;
use GouveaTech\Core\Exception\ProviderCycleException;
use GouveaTech\Core\Exception\ShutdownException;
use GouveaTech\Core\Exception\ScopeCleanupException;
use GouveaTech\Core\Exception\ScopeNotActiveException;
use GouveaTech\Core\Lifecycle\ExecutionScope;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Core\Module\VersionConstraint;
use GouveaTech\Core\Provider\ServiceProvider;

final class WorkScopedService
{
}

final class FiberScopeResource implements DisposableInterface
{
    public int $closeCount = 0;
    public bool $failOnClose = false;

    public function close(): void
    {
        ++$this->closeCount;
        if ($this->failOnClose) {
            throw new \RuntimeException('synthetic Fiber resource disposal failure');
        }
    }
}

final class RecordingProvider implements ServiceProvider
{
    private array $events;

    public function __construct(
        private readonly string $providerId,
        array &$events,
        private readonly array $requires = [],
        private readonly ?Closure $onRegister = null,
        private readonly ?Closure $onBoot = null,
        private readonly ?Closure $onShutdown = null,
    ) {
        $this->events =& $events;
    }

    public function id(): string
    {
        return $this->providerId;
    }

    public function dependencies(): array
    {
        return $this->requires;
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $this->events[] = $this->providerId . ':register';
        if ($this->onRegister !== null) {
            ($this->onRegister)($container, $configuration);
        }
    }

    public function boot(Application $application): void
    {
        $this->events[] = $this->providerId . ':boot';
        if ($this->onBoot !== null) {
            ($this->onBoot)($application);
        }
    }

    public function shutdown(Application $application): void
    {
        $this->events[] = $this->providerId . ':shutdown';
        if ($this->onShutdown !== null) {
            ($this->onShutdown)($application);
        }
    }
}

final class StubModule implements Module
{
    /** @param list<ServiceProvider> $moduleProviders @param array<string, mixed> $config */
    public function __construct(
        private readonly ModuleMetadata $moduleMetadata,
        private readonly array $moduleProviders = [],
        private readonly array $config = [],
    ) {
    }

    public function metadata(): ModuleMetadata
    {
        return $this->moduleMetadata;
    }

    public function configuration(): array
    {
        return $this->config;
    }

    public function providers(): array
    {
        return $this->moduleProviders;
    }
}

final class KernelModuleProviderTest extends TestCase
{
    public function testProvidersRegisterBeforeAnyBootAndShutdownInReverseOrder(): void
    {
        $events = [];
        $container = new Container();
        $app = new Application(container: $container);
        $app->registerProvider(new RecordingProvider('base', $events, [], static function (Container $container): void {
            $container->instance('base.service', new \stdClass());
        }));
        $app->registerProvider(new RecordingProvider(
            'feature',
            $events,
            ['base'],
            static function (Container $container): void { $container->instance('feature.service', new \stdClass()); },
            static function (Application $application): void {
                self::assertTrue($application->container()->has('base.service'));
                self::assertTrue($application->container()->has('feature.service'));
            },
        ));

        $app->boot();
        self::assertSame(ApplicationState::RUNNING, $app->state());
        self::assertSame(['base:register', 'feature:register', 'base:boot', 'feature:boot'], $events);
        $app->shutdown();
        self::assertSame(ApplicationState::STOPPED, $app->state());
        self::assertSame([
            'base:register', 'feature:register', 'base:boot', 'feature:boot',
            'feature:shutdown', 'base:shutdown',
        ], $events);
        $app->shutdown();
    }

    public function testModulesAreTopologicallyOrderedAndTheirConfigurationIsMerged(): void
    {
        $events = [];
        $app = new Application(new ConfigRepository(['module' => ['winner' => 'application']]));
        $providerB = new RecordingProvider('module-b-provider', $events);
        $providerA = new RecordingProvider('module-a-provider', $events, ['module-b-provider']);
        $app->addModule(new StubModule(
            new ModuleMetadata('module-a', '1.0.0', ['module-b' => '^1.0.0'], '^0.1.0'),
            [$providerA],
            ['module' => ['a' => true]],
        ));
        $app->addModule(new StubModule(
            new ModuleMetadata('module-b', '1.2.0', [], '^0.1.0'),
            [$providerB],
            ['module' => ['b' => true, 'winner' => 'module']],
        ));

        $app->boot();
        self::assertSame(true, $app->configuration()->get('module.a'));
        self::assertSame(true, $app->configuration()->get('module.b'));
        self::assertSame('application', $app->configuration()->get('module.winner'));
        self::assertSame([
            'module-b-provider:register', 'module-a-provider:register',
            'module-b-provider:boot', 'module-a-provider:boot',
        ], $events);
        $app->shutdown();
    }

    public function testModuleDependenciesOrderAllDependencyProvidersBeforeDependentProviders(): void
    {
        $events = [];
        $app = new Application();
        $app->addModule(new StubModule(
            new ModuleMetadata('billing', '1.0.0', ['bridge' => '^1.0.0']),
            [new RecordingProvider('billing.p', $events)],
        ));
        $app->addModule(new StubModule(
            new ModuleMetadata('bridge', '1.0.0', ['base' => '^1.0.0']),
            [],
        ));
        $app->addModule(new StubModule(
            new ModuleMetadata('base', '1.0.0'),
            [
                new RecordingProvider('base.main', $events, ['base.log']),
                new RecordingProvider('base.log', $events),
            ],
        ));

        $app->boot();
        self::assertSame(
            ['base.log:boot', 'base.main:boot', 'billing.p:boot'],
            array_values(array_filter($events, static fn (string $event): bool => str_ends_with($event, ':boot'))),
        );
        $app->shutdown();
    }

    public function testCaretAndTildeUpperBoundsExcludeNextVersionPrereleases(): void
    {
        foreach ([
            'alpha', 'beta', 'RC.1', 'dev', 'next', 'canary', 'nightly', 'snapshot',
            'experimental', 'milestone.1', 'm1', 'final', 'x', 'DEV', 'preview.7',
        ] as $label) {
            self::assertFalse(VersionConstraint::matches('2.0.0-' . $label, '^1.0.0'), $label);
            self::assertFalse(VersionConstraint::matches('1.3.0-' . $label, '~1.2.3'), $label);
        }

        self::assertTrue(VersionConstraint::matches('1.9.0', '^1.0.0'));
        self::assertTrue(VersionConstraint::matches('1.9.0+build.17', '^1.0.0'));
        self::assertTrue(VersionConstraint::matches('1.8.0-alpha', '^1.0.0'));
        self::assertFalse(VersionConstraint::matches('2.0.0', '^1.0.0'));
        self::assertFalse(VersionConstraint::matches('2.0.0+build.17', '^1.0.0'));
        self::assertFalse(VersionConstraint::matches('2.0.0-next+build.17', '^1.0.0'));

        self::assertFalse(VersionConstraint::matches('0.2.0-nightly', '^0.1.0'));
        self::assertFalse(VersionConstraint::matches('0.0.4-next', '^0.0.3'));
        self::assertFalse(VersionConstraint::matches('0.0.1-beta', '^0.0.0'));
        self::assertTrue(VersionConstraint::matches('0.1.9', '^0.1.0'));
        self::assertTrue(VersionConstraint::matches('0.0.3', '^0.0.3'));

        self::assertTrue(VersionConstraint::matches('1.2.9', '~1.2.3'));
        self::assertTrue(VersionConstraint::matches('1.2.4-beta', '~1.2.3'));
        self::assertFalse(VersionConstraint::matches('1.3.0', '~1.2.3'));
        self::assertFalse(VersionConstraint::matches('1.3.0-snapshot+build.2', '~1.2.3'));

        self::assertTrue(VersionConstraint::matches('2.0.0-beta', '<2.0.0'));
        self::assertTrue(VersionConstraint::matches('2.0.0-nightly', '>=1.0.0'));
        self::assertTrue(VersionConstraint::matches('2.0.0', '<=2.0.0'));
        self::assertTrue(VersionConstraint::matches('2.0.0', '>1.0.0'));
        self::assertTrue(VersionConstraint::matches('1.0.0', '=1.0.0'));
        self::assertFalse(VersionConstraint::matches('2.0.0-beta', '=2.0.0'));
    }

    public function testAbandonedFibersCloseNestedScopesImmediatelyWithoutCycleCollection(): void
    {
        $container = new Container();
        $container->bind(FiberScopeResource::class, lifetime: Lifetime::SCOPED);
        $app = new Application(container: $container);
        $app->boot();
        $events = [];
        $resources = [];

        for ($index = 0; $index < 200; ++$index) {
            $fiber = new Fiber(function () use ($app, $container, &$events, &$resources, $index): void {
                $app->run(WorkUnitType::JOB, function (ExecutionScope $outer) use ($app, $container, &$events, &$resources, $index): void {
                    $resources[] = $container->get(FiberScopeResource::class);
                    $outer->defer(static function () use (&$events, $index): void { $events[] = 'outer:' . $index; });
                    $app->run(WorkUnitType::CUSTOM, function (ExecutionScope $inner) use ($container, &$events, &$resources, $index): void {
                        $resources[] = $container->get(FiberScopeResource::class);
                        $inner->defer(static function () use (&$events, $index): void { $events[] = 'inner:' . $index; });
                        Fiber::suspend();
                    });
                });
            });
            $fiber->start();
            self::assertSame(2, $container->activeScopeCount());
            unset($fiber);

            self::assertSame(0, $container->activeScopeCount(), 'Abandoned Fiber must not wait for cycle collection.');
            self::assertSame(2 * ($index + 1), count($events));
            self::assertSame('inner:' . $index, $events[count($events) - 2]);
            self::assertSame('outer:' . $index, $events[count($events) - 1]);
        }

        self::assertCount(400, $resources);
        foreach ($resources as $resource) {
            self::assertSame(1, $resource->closeCount);
        }
        $app->shutdown();
        self::assertSame(ApplicationState::STOPPED, $app->state());
    }

    public function testDuplicateModulesAndProvidersAreRejected(): void
    {
        $events = [];
        $module = new StubModule(new ModuleMetadata('duplicate', '1.0.0'));
        $app = new Application();
        $app->addModule($module);
        $this->expectException(DuplicateModuleException::class);
        $app->addModule($module);
    }

    public function testProviderDuplicateAndCycleAreRejected(): void
    {
        $events = [];
        $app = new Application();
        $app->registerProvider(new RecordingProvider('same', $events));
        try {
            $app->registerProvider(new RecordingProvider('same', $events));
            self::fail('Provider IDs must be unique.');
        } catch (DuplicateProviderException) {
            self::assertTrue(true);
        }

        $cyclic = new Application();
        $cyclic->registerProvider(new RecordingProvider('left', $events, ['right']));
        $cyclic->registerProvider(new RecordingProvider('right', $events, ['left']));
        try {
            $cyclic->boot();
            self::fail('Provider cycles must fail bootstrap.');
        } catch (BootstrapException $failure) {
            self::assertInstanceOf(ProviderCycleException::class, $failure->getPrevious());
            self::assertSame(ApplicationState::FAILED, $cyclic->state());
        }
    }

    public function testMissingModuleDependencyAndModuleCycleFailBootstrap(): void
    {
        $missing = new Application();
        $missing->addModule(new StubModule(new ModuleMetadata('needs-data', '1.0.0', ['data' => '^1.0.0'])));
        try {
            $missing->boot();
            self::fail('A missing module must block bootstrap.');
        } catch (BootstrapException $failure) {
            self::assertInstanceOf(MissingModuleDependencyException::class, $failure->getPrevious());
        }

        $cyclic = new Application();
        $cyclic->addModule(new StubModule(new ModuleMetadata('left', '1.0.0', ['right' => '*'])));
        $cyclic->addModule(new StubModule(new ModuleMetadata('right', '1.0.0', ['left' => '*'])));
        try {
            $cyclic->boot();
            self::fail('Module cycles must block bootstrap.');
        } catch (BootstrapException $failure) {
            self::assertInstanceOf(ModuleCycleException::class, $failure->getPrevious());
        }
    }

    public function testModuleVersionAndCoreCompatibilityAreChecked(): void
    {
        $dependencyMismatch = new Application();
        $dependencyMismatch->addModule(new StubModule(new ModuleMetadata('app', '1.0.0', ['base' => '^2.0.0'])));
        $dependencyMismatch->addModule(new StubModule(new ModuleMetadata('base', '1.5.0')));
        try {
            $dependencyMismatch->boot();
            self::fail('Unsupported module dependency versions must be rejected.');
        } catch (BootstrapException $failure) {
            self::assertSame('module validation', $failure->phase);
        }

        $coreMismatch = new Application();
        $coreMismatch->addModule(new StubModule(new ModuleMetadata('future', '1.0.0', [], '^9.0.0')));
        try {
            $coreMismatch->boot();
            self::fail('Unsupported core constraints must be rejected.');
        } catch (BootstrapException $failure) {
            self::assertSame(ApplicationState::FAILED, $coreMismatch->state());
        }
    }

    public function testBootFailureCleansFailedAndPreviouslyBootedProviders(): void
    {
        $events = [];
        $app = new Application();
        $app->registerProvider(new RecordingProvider('first', $events));
        $app->registerProvider(new RecordingProvider(
            'second',
            $events,
            ['first'],
            null,
            static function (): void { throw new \RuntimeException('synthetic provider failure'); },
        ));

        try {
            $app->boot();
            self::fail('A provider boot failure must fail bootstrap.');
        } catch (BootstrapException $failure) {
            self::assertSame('provider boot', $failure->phase);
            self::assertSame('second', $failure->providerId);
            self::assertSame('synthetic provider failure', $failure->getPrevious()?->getMessage());
        }
        self::assertSame(ApplicationState::FAILED, $app->state());
        self::assertSame([
            'first:register', 'second:register', 'first:boot', 'second:boot',
            'second:shutdown', 'first:shutdown',
        ], $events);
    }

    public function testScopedServicesAreFreshForJobsAndFibersInPersistentApplication(): void
    {
        $container = new Container();
        $container->bind(WorkScopedService::class, lifetime: Lifetime::SCOPED);
        $app = new Application(container: $container);
        $app->boot();

        $first = $app->run(WorkUnitType::JOB, fn (): WorkScopedService => $container->get(WorkScopedService::class), 'job-1');
        $second = $app->run(WorkUnitType::JOB, fn (): WorkScopedService => $container->get(WorkScopedService::class), 'job-2');
        self::assertNotSame($first, $second);

        $parent = null;
        $child = null;
        $app->run(WorkUnitType::HTTP_REQUEST, function () use ($app, $container, &$parent, &$child): void {
            $parent = $container->get(WorkScopedService::class);
            $fiber = new Fiber(function () use ($app, $container, &$child): void {
                $child = $app->run(WorkUnitType::FIBER, fn (): WorkScopedService => $container->get(WorkScopedService::class));
            });
            $fiber->start();
        });
        self::assertNotSame($parent, $child);
        $app->shutdown();
    }

    public function testDiscardedSuspendedFiberRunsFinallyAndDoesNotBlockShutdown(): void
    {
        $container = new Container();
        $container->bind(FiberScopeResource::class, lifetime: Lifetime::SCOPED);
        $app = new Application(container: $container);
        $app->boot();
        $resource = null;
        $cleanupCount = 0;

        $fiber = new Fiber(function () use ($app, $container, &$resource, &$cleanupCount): void {
            $app->run(WorkUnitType::FIBER, function (ExecutionScope $scope) use ($container, &$resource, &$cleanupCount): void {
                $resource = $container->get(FiberScopeResource::class);
                $scope->defer(static function () use (&$cleanupCount): void { ++$cleanupCount; });
                Fiber::suspend();
            });
        });
        $fiber->start();

        self::assertSame(1, $container->activeScopeCount());
        self::assertSame(0, $resource->closeCount);
        unset($fiber);

        self::assertSame(1, $resource->closeCount);
        self::assertSame(1, $cleanupCount);
        self::assertSame(0, $container->activeScopeCount());
        $app->shutdown();
        self::assertSame(ApplicationState::STOPPED, $app->state());
    }

    public function testSuspendedFiberScopesCanBeClosedWithExternalReferenceAndResumeSafely(): void
    {
        $container = new Container();
        $container->bind(FiberScopeResource::class, lifetime: Lifetime::SCOPED);
        $app = new Application(container: $container);
        $app->boot();
        $resources = [];
        $events = [];
        $resumeFailure = null;

        $fiber = new Fiber(function () use ($app, $container, &$resources, &$events, &$resumeFailure): void {
            $app->run(WorkUnitType::FIBER, function (ExecutionScope $outer) use ($app, $container, &$resources, &$events, &$resumeFailure): void {
                $resources[] = $container->get(FiberScopeResource::class);
                $outer->defer(function () use (&$events, $container, $outer): void {
                    self::assertSame($outer, $container->currentScope());
                    $events[] = 'outer';
                });
                $app->run(WorkUnitType::CUSTOM, function (ExecutionScope $inner) use ($container, &$resources, &$events, &$resumeFailure): void {
                    $resources[] = $container->get(FiberScopeResource::class);
                    $resources[1]->failOnClose = true;
                    $inner->defer(function () use (&$events, $container, $inner): void {
                        self::assertSame($inner, $container->currentScope());
                        $events[] = 'inner';
                    });
                    Fiber::suspend();
                    try {
                        $container->get(FiberScopeResource::class);
                    } catch (\Throwable $failure) {
                        $resumeFailure = $failure;
                    }
                });
            });
        });
        $fiber->start();

        try {
            $container->closeFiberScopes($fiber);
            self::fail('A failing resource close must be reported after all scope cleanup runs.');
        } catch (ScopeCleanupException $failure) {
            self::assertNull($failure->workFailure);
            self::assertCount(1, $failure->cleanupFailures);
            self::assertSame('synthetic Fiber resource disposal failure', $failure->cleanupFailures[0]->getMessage());
        }
        self::assertSame(['inner', 'outer'], $events);
        self::assertSame([1, 1], array_map(static fn (FiberScopeResource $resource): int => $resource->closeCount, $resources));
        self::assertSame(0, $container->activeScopeCount());

        $fiber->resume();
        self::assertTrue($fiber->isTerminated());
        self::assertInstanceOf(ScopeNotActiveException::class, $resumeFailure);
        self::assertSame([1, 1], array_map(static fn (FiberScopeResource $resource): int => $resource->closeCount, $resources));
        $app->shutdown();
        self::assertSame(ApplicationState::STOPPED, $app->state());
    }

    public function testExplicitFiberScopeClosureAllowsShutdownWhileFiberReferenceRemains(): void
    {
        $container = new Container();
        $app = new Application(container: $container);
        $app->boot();
        $fiber = new Fiber(function () use ($app): void {
            $app->run(WorkUnitType::FIBER, static function (): void { Fiber::suspend(); });
        });
        $fiber->start();

        $container->closeFiberScopes($fiber);
        self::assertTrue($fiber->isSuspended());
        self::assertSame(0, $container->activeScopeCount());
        $app->shutdown();
        self::assertSame(ApplicationState::STOPPED, $app->state());
    }

    public function testResumedFiberCompletesNormallyAndClosesItsScope(): void
    {
        $container = new Container();
        $container->bind(FiberScopeResource::class, lifetime: Lifetime::SCOPED);
        $app = new Application(container: $container);
        $app->boot();
        $resource = null;

        $fiber = new Fiber(function () use ($app, $container, &$resource): void {
            $app->run(WorkUnitType::FIBER, function () use ($container, &$resource): void {
                $resource = $container->get(FiberScopeResource::class);
                Fiber::suspend();
                self::assertSame($resource, $container->get(FiberScopeResource::class));
            });
        });
        $fiber->start();
        self::assertSame(1, $container->activeScopeCount());
        $fiber->resume();

        self::assertTrue($fiber->isTerminated());
        self::assertSame(1, $resource->closeCount);
        self::assertSame(0, $container->activeScopeCount());
        $app->shutdown();
    }

    public function testFiberWorkFailureRemainsPrimaryWhenScopeCleanupAlsoFails(): void
    {
        $container = new Container();
        $app = new Application(container: $container);
        $app->boot();
        $fiber = new Fiber(function () use ($app): void {
            $app->run(WorkUnitType::FIBER, function (ExecutionScope $scope): void {
                $scope->defer(static function (): void { throw new \RuntimeException('synthetic Fiber cleanup failure'); });
                Fiber::suspend();
                throw new \LogicException('synthetic Fiber work failure');
            });
        });
        $fiber->start();

        try {
            $fiber->resume();
            self::fail('Fiber work and cleanup failures must be reported.');
        } catch (ScopeCleanupException $failure) {
            self::assertSame('synthetic Fiber work failure', $failure->workFailure?->getMessage());
            self::assertCount(1, $failure->cleanupFailures);
            self::assertSame('synthetic Fiber cleanup failure', $failure->cleanupFailures[0]->getMessage());
        }
        self::assertSame(0, $container->activeScopeCount());
        $app->shutdown();
    }

    public function testRunExceptionsAlwaysCloseScopesAndShutdownWaitsForWork(): void
    {
        $container = new Container();
        $app = new Application(container: $container);
        $app->boot();

        try {
            $app->run(WorkUnitType::TEST, function (ExecutionScope $scope) use ($app): void {
                $scope->defer(static function (): void { throw new \RuntimeException('cleanup'); });
                try {
                    $app->shutdown();
                    self::fail('Shutdown must wait until the current scope ends.');
                } catch (InvalidApplicationStateException) {
                    self::assertSame(ApplicationState::RUNNING, $app->state());
                }
                throw new \LogicException('work failure');
            });
            self::fail('Work and cleanup failures must be reported.');
        } catch (ScopeCleanupException $failure) {
            self::assertSame('work failure', $failure->workFailure?->getMessage());
            self::assertCount(1, $failure->cleanupFailures);
        }
        self::assertSame(0, $container->activeScopeCount());
        self::assertSame(ApplicationState::RUNNING, $app->state());
        $app->shutdown();
    }

    public function testDuplicateBootstrapAndLateRegistrationAreRejected(): void
    {
        $app = new Application();
        $app->boot();
        try {
            $app->boot();
            self::fail('The application must not bootstrap twice.');
        } catch (InvalidApplicationStateException) {
            self::assertTrue(true);
        }
        $this->expectException(InvalidApplicationStateException::class);
        $app->addModule(new StubModule(new ModuleMetadata('late', '1.0.0')));
    }

    public function testShutdownAttemptsEveryProviderAndReportsFailures(): void
    {
        $events = [];
        $app = new Application();
        $app->registerProvider(new RecordingProvider('first', $events));
        $app->registerProvider(new RecordingProvider(
            'last',
            $events,
            ['first'],
            null,
            null,
            static function (): void { throw new \RuntimeException('synthetic shutdown failure'); },
        ));
        $app->boot();

        try {
            $app->shutdown();
            self::fail('Shutdown failures must be reported after all providers run.');
        } catch (ShutdownException $failure) {
            self::assertCount(1, $failure->failures);
        }
        self::assertSame(ApplicationState::STOPPED, $app->state());
        self::assertSame([
            'first:register', 'last:register', 'first:boot', 'last:boot',
            'last:shutdown', 'first:shutdown',
        ], $events);
    }
}

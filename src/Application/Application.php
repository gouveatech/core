<?php

declare(strict_types=1);

namespace GouveaTech\Core\Application;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use GouveaTech\Core\Lifecycle\ExecutionScope;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleRegistry;
use GouveaTech\Core\Provider\ProviderRegistry;
use GouveaTech\Core\Provider\ServiceProvider;

/** The application composition root for configuration, providers, modules, and work units. */
final class Application
{
    private Kernel $kernel;
    private ModuleRegistry $modules;
    private ProviderRegistry $providers;
    private ConfigRepository $configuration;
    private Container $container;
    private Environment $environment;

    public function __construct(
        ?ConfigRepository $configuration = null,
        ?Container $container = null,
        ?Environment $environment = null,
    ) {
        $this->configuration = $configuration ?? new ConfigRepository();
        $this->container = $container ?? new Container();
        $this->environment = $environment ?? Environment::fromProcess();
        $this->modules = new ModuleRegistry();
        $this->providers = new ProviderRegistry();
        $this->kernel = new Kernel($this, $this->modules, $this->providers);
    }

    public function state(): ApplicationState
    {
        return $this->kernel->state();
    }

    public function configuration(): ConfigRepository
    {
        return $this->configuration;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function environment(): Environment
    {
        return $this->environment;
    }

    public function addModule(Module $module): self
    {
        $this->assertCreated();
        $this->modules->add($module);
        return $this;
    }

    public function registerProvider(ServiceProvider $provider): self
    {
        $this->assertCreated();
        $this->providers->add($provider);
        return $this;
    }

    public function boot(): void
    {
        $this->kernel->boot();
    }

    /** @param callable(ExecutionScope): mixed $operation */
    public function run(WorkUnitType $type, callable $operation, string $label = ''): mixed
    {
        if ($this->state() !== ApplicationState::RUNNING) {
            throw new InvalidApplicationStateException('Work units can run only while the application is running.');
        }
        return $this->container->runInScope($type, $operation, $label);
    }

    public function shutdown(): void
    {
        $this->kernel->shutdown();
    }

    private function assertCreated(): void
    {
        if ($this->state() !== ApplicationState::CREATED) {
            throw new InvalidApplicationStateException('Modules and providers must be registered before bootstrap.');
        }
    }
}

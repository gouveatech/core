<?php

declare(strict_types=1);

namespace GouveaTech\Core\Application;

use Throwable;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use GouveaTech\Core\Exception\ShutdownException;
use GouveaTech\Core\Module\ModuleRegistry;
use GouveaTech\Core\Provider\ProviderRegistry;
use GouveaTech\Core\Provider\ServiceProvider;

/** Controls deterministic application bootstrap, provider phases, execution, and shutdown. */
final class Kernel
{
    private ApplicationState $state = ApplicationState::CREATED;

    /** @var list<ServiceProvider> */
    private array $bootedProviders = [];

    public function __construct(
        private readonly Application $application,
        private readonly ModuleRegistry $modules,
        private readonly ProviderRegistry $providers,
    ) {
    }

    public function state(): ApplicationState
    {
        return $this->state;
    }

    public function boot(): void
    {
        if ($this->state !== ApplicationState::CREATED) {
            throw new InvalidApplicationStateException("Application bootstrap is not valid from state '{$this->state->value}'.");
        }
        $this->state = ApplicationState::BOOTSTRAPPING;
        $phase = 'module validation';
        $providerId = null;

        try {
            $moduleOrder = $this->modules->ordered();
            $providersByModule = [];
            foreach ($moduleOrder as $module) {
                $metadata = $module->metadata();
                $moduleConfiguration = $module->configuration();
                if ($moduleConfiguration !== []) {
                    $this->application->configuration()->addSource('module:' . $metadata->id, $moduleConfiguration, 25);
                }
                $requiredProviderIds = [];
                foreach (array_keys($metadata->dependencies) as $dependencyId) {
                    array_push($requiredProviderIds, ...($providersByModule[$dependencyId] ?? []));
                }
                $requiredProviderIds = array_values(array_unique($requiredProviderIds));
                $moduleProviderIds = [];
                foreach ($module->providers() as $provider) {
                    $this->providers->add($provider, $requiredProviderIds);
                    $moduleProviderIds[] = $provider->id();
                }
                $providersByModule[$metadata->id] = array_values(array_unique([
                    ...$requiredProviderIds,
                    ...$moduleProviderIds,
                ]));
            }
            $this->modules->freeze();
            $this->application->configuration()->freeze();

            $orderedProviders = $this->providers->ordered();
            $phase = 'provider register';
            foreach ($orderedProviders as $provider) {
                $providerId = $provider->id();
                $provider->register($this->application->container(), $this->application->configuration());
            }

            $this->application->container()->freeze();
            $phase = 'provider boot';
            foreach ($orderedProviders as $provider) {
                $providerId = $provider->id();
                // A provider may allocate resources before its boot method fails.
                $this->bootedProviders[] = $provider;
                $provider->boot($this->application);
            }

            $this->state = ApplicationState::RUNNING;
        } catch (Throwable $failure) {
            $this->state = ApplicationState::FAILED;
            try {
                $this->application->configuration()->freeze();
            } catch (Throwable) {
                // Preserve the bootstrap failure.
            }
            $this->application->container()->freeze();
            foreach (array_reverse($this->bootedProviders) as $provider) {
                try {
                    $provider->shutdown($this->application);
                } catch (Throwable) {
                    // Preserve the bootstrap failure while still attempting reverse-order cleanup.
                }
            }
            try {
                $this->application->container()->close();
            } catch (Throwable) {
                // Preserve the bootstrap failure.
            }
            throw new BootstrapException($phase, $providerId, $failure);
        }
    }

    public function shutdown(): void
    {
        if ($this->state === ApplicationState::STOPPED) {
            return;
        }
        if ($this->state !== ApplicationState::RUNNING) {
            throw new InvalidApplicationStateException("Application shutdown is not valid from state '{$this->state->value}'.");
        }
        if ($this->application->container()->activeScopeCount() > 0) {
            throw new InvalidApplicationStateException('Application shutdown requires all execution scopes to finish.');
        }

        $this->state = ApplicationState::STOPPING;
        $failures = [];
        foreach (array_reverse($this->bootedProviders) as $provider) {
            try {
                $provider->shutdown($this->application);
            } catch (Throwable $failure) {
                $failures[] = $failure;
            }
        }
        try {
            $this->application->container()->close();
        } catch (Throwable $failure) {
            $failures[] = $failure;
        }
        $this->state = ApplicationState::STOPPED;
        if ($failures !== []) {
            throw new ShutdownException($failures);
        }
    }
}

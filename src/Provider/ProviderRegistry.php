<?php

declare(strict_types=1);

namespace GouveaTech\Core\Provider;

use GouveaTech\Core\Exception\DuplicateProviderException;
use GouveaTech\Core\Exception\MissingProviderDependencyException;
use GouveaTech\Core\Exception\ProviderCycleException;

/** Explicit provider registry with deterministic dependency ordering. */
final class ProviderRegistry
{
    /** @var array<string, ServiceProvider> */
    private array $providers = [];

    public function add(ServiceProvider $provider): self
    {
        $id = $provider->id();
        if ($id === '') {
            throw new DuplicateProviderException('Service provider IDs must not be empty.');
        }
        if (isset($this->providers[$id])) {
            throw new DuplicateProviderException("The service provider '{$id}' is already registered.");
        }
        $this->providers[$id] = $provider;
        return $this;
    }

    /** @return list<ServiceProvider> */
    public function ordered(): array
    {
        foreach ($this->providers as $provider) {
            foreach ($provider->dependencies() as $dependency) {
                if (!isset($this->providers[$dependency])) {
                    throw new MissingProviderDependencyException("Provider '{$provider->id()}' requires missing provider '{$dependency}'.");
                }
            }
        }

        $ordered = [];
        $remaining = $this->providers;
        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $id => $provider) {
                if (array_diff($provider->dependencies(), array_keys($ordered)) === []) {
                    $ordered[$id] = $provider;
                    unset($remaining[$id]);
                    $progress = true;
                }
            }
            if (!$progress) {
                throw new ProviderCycleException('Service provider dependencies contain a cycle: ' . implode(', ', array_keys($remaining)) . '.');
            }
        }

        return array_values($ordered);
    }
}

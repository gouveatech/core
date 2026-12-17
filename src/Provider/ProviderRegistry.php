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

    /** @var array<string, list<string>> */
    private array $additionalDependencies = [];

    /** @param list<string> $additionalDependencies */
    public function add(ServiceProvider $provider, array $additionalDependencies = []): self
    {
        $id = $provider->id();
        if ($id === '') {
            throw new DuplicateProviderException('Service provider IDs must not be empty.');
        }
        if (isset($this->providers[$id])) {
            throw new DuplicateProviderException("The service provider '{$id}' is already registered.");
        }
        $this->providers[$id] = $provider;
        $this->additionalDependencies[$id] = array_values(array_unique($additionalDependencies));
        return $this;
    }

    /** @return list<ServiceProvider> */
    public function ordered(): array
    {
        foreach ($this->providers as $provider) {
            $dependencies = [
                ...$provider->dependencies(),
                ...($this->additionalDependencies[$provider->id()] ?? []),
            ];
            foreach ($dependencies as $dependency) {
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
                $dependencies = [
                    ...$provider->dependencies(),
                    ...($this->additionalDependencies[$id] ?? []),
                ];
                if (array_diff($dependencies, array_keys($ordered)) === []) {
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

<?php

declare(strict_types=1);

namespace GouveaTech\Core\Module;

use GouveaTech\Core\Exception\DuplicateModuleException;
use GouveaTech\Core\Exception\IncompatibleModuleException;
use GouveaTech\Core\Exception\MissingModuleDependencyException;
use GouveaTech\Core\FrameworkVersion;

/** Holds explicitly registered modules and returns a stable dependency order. */
final class ModuleRegistry
{
    /** @var array<string, Module> */
    private array $modules = [];

    private bool $frozen = false;

    public function add(Module $module): self
    {
        if ($this->frozen) {
            throw new DuplicateModuleException('Module registration is frozen after bootstrap.');
        }
        $metadata = $module->metadata();
        if (isset($this->modules[$metadata->id])) {
            throw new DuplicateModuleException("The module '{$metadata->id}' is already registered.");
        }
        $this->modules[$metadata->id] = $module;
        return $this;
    }

    /** @return list<Module> */
    public function ordered(): array
    {
        $ordered = [];
        $remaining = $this->modules;
        foreach ($remaining as $module) {
            $metadata = $module->metadata();
            if (!VersionConstraint::matches(FrameworkVersion::VERSION, $metadata->coreConstraint)) {
                throw new IncompatibleModuleException("Module '{$metadata->id}' does not support GT Core " . FrameworkVersion::VERSION . '.');
            }
            foreach ($metadata->dependencies as $dependencyId => $constraint) {
                if (!isset($this->modules[$dependencyId])) {
                    throw new MissingModuleDependencyException("Module '{$metadata->id}' requires missing module '{$dependencyId}'.");
                }
                $dependencyVersion = $this->modules[$dependencyId]->metadata()->version;
                if (!VersionConstraint::matches($dependencyVersion, $constraint)) {
                    throw new IncompatibleModuleException("Module '{$metadata->id}' does not support dependency '{$dependencyId}' version '{$dependencyVersion}'.");
                }
            }
        }

        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $id => $module) {
                $dependencies = array_keys($module->metadata()->dependencies);
                if (array_diff($dependencies, array_keys($ordered)) === []) {
                    $ordered[$id] = $module;
                    unset($remaining[$id]);
                    $progress = true;
                }
            }
            if (!$progress) {
                throw new \GouveaTech\Core\Exception\ModuleCycleException(
                    'Module dependencies contain a cycle: ' . implode(', ', array_keys($remaining)) . '.',
                );
            }
        }

        return array_values($ordered);
    }

    public function freeze(): void
    {
        $this->frozen = true;
    }
}

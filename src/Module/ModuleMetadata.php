<?php

declare(strict_types=1);

namespace GouveaTech\Core\Module;

use GouveaTech\Core\Exception\InvalidModuleMetadataException;

/** Stable metadata used to resolve module requirements without installing packages at runtime. */
final class ModuleMetadata
{
    /** @var array<string, string> module ID => supported version constraint */
    public readonly array $dependencies;

    /** @param array<array-key, mixed> $dependencies module ID => supported version constraint */
    public function __construct(
        public readonly string $id,
        public readonly string $version,
        array $dependencies = [],
        public readonly string $coreConstraint = '*',
    ) {
        if (preg_match('/^[a-z][a-z0-9._-]*$/', $id) !== 1) {
            throw new InvalidModuleMetadataException('Module IDs must start with a lowercase letter and contain only lowercase letters, digits, dots, underscores, or hyphens.');
        }
        if (preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $version) !== 1) {
            throw new InvalidModuleMetadataException("Module '{$id}' must declare a semantic version.");
        }
        $validatedDependencies = [];
        foreach ($dependencies as $dependencyId => $constraint) {
            if (!is_string($dependencyId) || !is_string($constraint) || $dependencyId === '') {
                throw new InvalidModuleMetadataException("Module '{$id}' has an invalid dependency declaration.");
            }
            VersionConstraint::assertSupported($constraint);
            $validatedDependencies[$dependencyId] = $constraint;
        }
        $this->dependencies = $validatedDependencies;
        VersionConstraint::assertSupported($coreConstraint);
    }
}

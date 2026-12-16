<?php

declare(strict_types=1);

namespace GouveaTech\Core\Config;

use GouveaTech\Core\Exception\ConfigurationFrozenException;
use GouveaTech\Core\Exception\InvalidConfigurationException;
use GouveaTech\Core\Exception\MissingConfigurationException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;

/** Deterministic hierarchical configuration with explicit source precedence. */
final class ConfigRepository
{
    /** @var array<string, array{priority: int, sequence: int, values: array<string, mixed>}> */
    private array $sources = [];

    /** @var array<string, mixed>|null */
    private ?array $resolved = null;

    private bool $frozen = false;
    private int $sequence = 0;

    /**
     * The constructor source is the application's base configuration at priority 100.
     * @param array<string, mixed> $applicationValues
     */
    public function __construct(array $applicationValues = [])
    {
        if ($applicationValues !== []) {
            $this->addSource('application', $applicationValues, 100);
        }
    }

    /** @param array<string, mixed> $values */
    public function addSource(string $name, array $values, int $priority = 100): self
    {
        $this->assertMutable();
        if ($name === '' || array_key_exists($name, $this->sources)) {
            throw new InvalidConfigurationException('Configuration source names must be unique and non-empty.');
        }
        $this->sources[$name] = ['priority' => $priority, 'sequence' => $this->sequence++, 'values' => $values];
        $this->resolved = null;
        return $this;
    }

    public function loadPhp(
        string $sourceName,
        string $baseDirectory,
        string $relativePath,
        int $priority = 50,
        ?ConfigFileLoader $loader = null,
    ): self {
        return $this->addSource($sourceName, ($loader ?? new ConfigFileLoader())->php($baseDirectory, $relativePath), $priority);
    }

    public function loadJson(
        string $sourceName,
        string $baseDirectory,
        string $relativePath,
        int $priority = 50,
        ?ConfigFileLoader $loader = null,
    ): self {
        return $this->addSource($sourceName, ($loader ?? new ConfigFileLoader())->json($baseDirectory, $relativePath), $priority);
    }

    /** Load a trusted environment-specific PHP or JSON file such as production.php. */
    public function loadEnvironment(
        string $environment,
        string $baseDirectory,
        string $format = 'php',
        int $priority = 75,
        ?ConfigFileLoader $loader = null,
    ): self {
        if (preg_match('/^[a-z0-9][a-z0-9._-]*$/', $environment) !== 1) {
            throw new InvalidConfigurationException('The application environment name is invalid.');
        }
        $relativePath = $environment . ($format === 'php' ? '.php' : ($format === 'json' ? '.json' : ''));
        if ($format !== 'php' && $format !== 'json') {
            throw new InvalidConfigurationException('Environment configuration format must be PHP or JSON.');
        }
        $fileLoader = $loader ?? new ConfigFileLoader();
        $values = $format === 'php'
            ? $fileLoader->php($baseDirectory, $relativePath)
            : $fileLoader->json($baseDirectory, $relativePath);

        return $this->addSource('environment:' . $environment, $values, $priority);
    }

    public function has(string $key): bool
    {
        $this->lookup($key, $exists);
        return $exists;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->lookup($key, $exists);
        return $exists ? $value : $default;
    }

    public function requireValue(string $key): mixed
    {
        $value = $this->lookup($key, $exists);
        if (!$exists) {
            throw new MissingConfigurationException("Required configuration key '{$key}' is missing.");
        }
        return $value;
    }

    public function string(string $key, ?string $default = null): ?string
    {
        $value = $this->get($key, $default);
        if ($value !== null && !is_string($value)) {
            throw new InvalidConfigurationException("Configuration key '{$key}' must be a string or null.");
        }
        return $value;
    }

    public function integer(string $key, ?int $default = null): ?int
    {
        $value = $this->get($key, $default);
        if ($value !== null && !is_int($value)) {
            throw new InvalidConfigurationException("Configuration key '{$key}' must be an integer or null.");
        }
        return $value;
    }

    public function boolean(string $key, ?bool $default = null): ?bool
    {
        $value = $this->get($key, $default);
        if ($value !== null && !is_bool($value)) {
            throw new InvalidConfigurationException("Configuration key '{$key}' must be a boolean or null.");
        }
        return $value;
    }

    public function freeze(): void
    {
        $this->resolvedValues();
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    /** Configuration may contain secrets and is deliberately not serializable. */
    public function __serialize(): array
    {
        throw new SensitiveDataSerializationException('Configuration state cannot be serialized.');
    }

    /** @param-out bool $exists */
    private function lookup(string $key, ?bool &$exists = null): mixed
    {
        $exists = false;
        if ($key === '') {
            return null;
        }
        $cursor = $this->resolvedValues();
        foreach (explode('.', $key) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }
        $exists = true;
        return $cursor;
    }

    /** @return array<string, mixed> */
    private function resolvedValues(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }
        $sources = array_values($this->sources);
        usort($sources, static fn (array $left, array $right): int => [$left['priority'], $left['sequence']] <=> [$right['priority'], $right['sequence']]);
        /** @var array<string, mixed> $merged */
        $merged = [];
        foreach ($sources as $source) {
            $merged = $this->merge($merged, $source['values']);
        }
        $this->resolved = $merged;
        return $merged;
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $overlay
     * @return array<string, mixed>
     */
    private function merge(array $base, array $overlay): array
    {
        foreach ($overlay as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && !array_is_list($value) && !array_is_list($base[$key])) {
                $base[$key] = $this->mergeNested($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    /**
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $overlay
     * @return array<array-key, mixed>
     */
    private function mergeNested(array $base, array $overlay): array
    {
        foreach ($overlay as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && !array_is_list($value) && !array_is_list($base[$key])) {
                $base[$key] = $this->mergeNested($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    private function assertMutable(): void
    {
        if ($this->frozen) {
            throw new ConfigurationFrozenException('Configuration sources are frozen after bootstrap.');
        }
    }
}

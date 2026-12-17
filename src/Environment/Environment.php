<?php

declare(strict_types=1);

namespace GouveaTech\Core\Environment;

use GouveaTech\Core\Exception\InvalidEnvironmentValueException;
use GouveaTech\Core\Exception\MissingEnvironmentVariableException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;

/** An explicit, read-only view of environment variables. */
final class Environment
{
    /** @var array<string, string> */
    private readonly array $values;

    /** @param array<array-key, mixed> $values */
    public function __construct(array $values)
    {
        $validated = [];
        foreach ($values as $name => $value) {
            if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1 || !is_string($value)) {
                throw new InvalidEnvironmentValueException('Environment names and values must be valid strings.');
            }
            $validated[$name] = $value;
        }
        $this->values = $validated;
    }

    public static function fromProcess(): self
    {
        $values = getenv();
        $filtered = [];
        foreach ($values as $key => $value) {
            if (self::isTrustedProcessVariableName($key)) {
                $filtered[$key] = $value;
            }
        }
        $values = $filtered;
        foreach ($_ENV as $key => $value) {
            if (self::isTrustedProcessVariableName($key)
                && is_string($value) && !array_key_exists($key, $values)) {
                $values[$key] = $value;
            }
        }
        return new self($values);
    }

    private static function isTrustedProcessVariableName(mixed $name): bool
    {
        if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            return false;
        }

        $normalized = strtoupper($name);
        return !str_starts_with($normalized, 'HTTP_')
            && !in_array($normalized, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    public function get(string $name, ?string $default = null): ?string
    {
        return $this->values[$name] ?? $default;
    }

    public function require(string $name): string
    {
        if (!$this->has($name)) {
            throw new MissingEnvironmentVariableException("Required environment variable '{$name}' is missing.");
        }
        return $this->values[$name];
    }

    public function boolean(string $name, ?bool $default = null): ?bool
    {
        if (!$this->has($name)) {
            return $default;
        }
        $value = strtolower(trim($this->values[$name]));
        return match ($value) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => throw new InvalidEnvironmentValueException("Environment variable '{$name}' is not a recognized boolean."),
        };
    }

    public function integer(string $name, ?int $default = null): ?int
    {
        if (!$this->has($name)) {
            return $default;
        }
        $value = trim($this->values[$name]);
        $validated = filter_var($value, FILTER_VALIDATE_INT);
        if ($validated === false || preg_match('/^[+-]?\d+$/', $value) !== 1) {
            throw new InvalidEnvironmentValueException("Environment variable '{$name}' is not a valid integer.");
        }
        return $validated;
    }

    /** Conventional application environment; custom names are allowed. */
    public function applicationName(string $variable = 'APP_ENV', string $default = 'production'): string
    {
        $name = strtolower(trim($this->get($variable, $default) ?? $default));
        if (preg_match('/^[a-z0-9][a-z0-9._-]*$/', $name) !== 1) {
            throw new InvalidEnvironmentValueException("Environment variable '{$variable}' has an invalid application environment name.");
        }
        return $name;
    }

    public function isProduction(): bool
    {
        return $this->applicationName() === 'production';
    }

    /** Environment variables may contain secrets and are deliberately not serializable. */
    public function __serialize(): array
    {
        throw new SensitiveDataSerializationException('Environment state cannot be serialized.');
    }
}

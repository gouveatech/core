<?php

declare(strict_types=1);

namespace GouveaTech\Core\Module;

use GouveaTech\Core\Exception\InvalidModuleMetadataException;

/** Small documented semver constraint subset for module compatibility checks. */
final class VersionConstraint
{
    public static function assertSupported(string $constraint): void
    {
        if (self::parse($constraint) === null) {
            throw new InvalidModuleMetadataException("Unsupported module version constraint '{$constraint}'.");
        }
    }

    public static function matches(string $version, string $constraint): bool
    {
        $parsed = self::parse($constraint);
        if ($parsed === null) {
            throw new InvalidModuleMetadataException("Unsupported module version constraint '{$constraint}'.");
        }
        if ($parsed['operator'] === '*') {
            return true;
        }

        $comparison = version_compare($version, $parsed['version']);
        return match ($parsed['operator']) {
            '^' => $comparison >= 0 && version_compare(self::numericVersion($version), $parsed['upper'] ?? $parsed['version']) < 0,
            '~' => $comparison >= 0 && version_compare(self::numericVersion($version), $parsed['upper'] ?? $parsed['version']) < 0,
            '>=' => $comparison >= 0,
            '<=' => $comparison <= 0,
            '>' => $comparison > 0,
            '<' => $comparison < 0,
            '=' => $comparison === 0,
            default => false,
        };
    }

    /** @return array{operator: string, version: string, upper: ?string}|null */
    private static function parse(string $constraint): ?array
    {
        $constraint = trim($constraint);
        if ($constraint === '*') {
            return ['operator' => '*', 'version' => '0.0.0', 'upper' => null];
        }
        if (preg_match('/^(\^|~|>=|<=|>|<|=)?(\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?)$/', $constraint, $matches) !== 1) {
            return null;
        }

        $operator = $matches[1] !== '' ? $matches[1] : '=';
        $version = $matches[2];
        $parts = array_map('intval', explode('.', explode('-', $version, 2)[0]));
        $upper = null;
        if ($operator === '^') {
            if ($parts[0] > 0) {
                $upper = ($parts[0] + 1) . '.0.0';
            } elseif ($parts[1] > 0) {
                $upper = '0.' . ($parts[1] + 1) . '.0';
            } else {
                $upper = '0.0.' . ($parts[2] + 1);
            }
        } elseif ($operator === '~') {
            $upper = $parts[0] . '.' . ($parts[1] + 1) . '.0';
        }

        return ['operator' => $operator, 'version' => $version, 'upper' => $upper];
    }

    private static function numericVersion(string $version): string
    {
        $withoutPrerelease = explode('-', $version, 2)[0];
        return explode('+', $withoutPrerelease, 2)[0];
    }
}

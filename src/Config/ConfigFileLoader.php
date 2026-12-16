<?php

declare(strict_types=1);

namespace GouveaTech\Core\Config;

use Throwable;
use GouveaTech\Core\Exception\ConfigurationFileException;

/** Loads trusted PHP and JSON files restricted to a canonical base directory. */
final class ConfigFileLoader
{
    /** @return array<string, mixed> */
    public function php(string $baseDirectory, string $relativePath): array
    {
        $path = $this->resolve($baseDirectory, $relativePath, '.php');
        try {
            $values = $this->asMap((static fn (string $file): mixed => require $file)($path), 'PHP');
        } catch (Throwable $failure) {
            throw new ConfigurationFileException('The trusted PHP configuration file could not be loaded.', 0, $failure);
        }
        return $values;
    }

    /** @return array<string, mixed> */
    public function json(string $baseDirectory, string $relativePath): array
    {
        $path = $this->resolve($baseDirectory, $relativePath, '.json');
        try {
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new ConfigurationFileException('The JSON configuration file could not be read.');
            }
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            $values = $this->asMap($decoded, 'JSON');
        } catch (Throwable $failure) {
            if ($failure instanceof ConfigurationFileException) {
                throw $failure;
            }
            throw new ConfigurationFileException('The JSON configuration file is invalid.', 0, $failure);
        }
        return $values;
    }

    /** @return array<string, mixed> */
    private function asMap(mixed $values, string $format): array
    {
        if (!is_array($values)) {
            throw new ConfigurationFileException("A {$format} configuration file must contain an object or associative array at its root.");
        }
        $map = [];
        foreach ($values as $key => $value) {
            if (!is_string($key)) {
                throw new ConfigurationFileException("A {$format} configuration file must use string keys at its root.");
            }
            $map[$key] = $value;
        }
        return $map;
    }

    private function resolve(string $baseDirectory, string $relativePath, string $extension): string
    {
        $base = realpath($baseDirectory);
        if ($base === false || !is_dir($base)) {
            throw new ConfigurationFileException('The configuration base directory is unavailable.');
        }
        if ($relativePath === '' || str_contains($relativePath, "\0")) {
            throw new ConfigurationFileException('The configuration path is invalid.');
        }

        $normalized = str_replace('\\', '/', $relativePath);
        if (str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:/', $normalized) === 1) {
            throw new ConfigurationFileException('Configuration paths must be relative to the trusted base directory.');
        }
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '..') {
                throw new ConfigurationFileException('Configuration paths cannot traverse outside their base directory.');
            }
        }
        if (strtolower(substr($normalized, -strlen($extension))) !== $extension) {
            throw new ConfigurationFileException('The configuration file extension is not supported.');
        }

        $candidate = realpath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized));
        if ($candidate === false || !is_file($candidate)) {
            throw new ConfigurationFileException('The configuration file does not exist inside its trusted base directory.');
        }
        $basePrefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $candidateForCompare = PHP_OS_FAMILY === 'Windows' ? strtolower($candidate) : $candidate;
        $prefixForCompare = PHP_OS_FAMILY === 'Windows' ? strtolower($basePrefix) : $basePrefix;
        if (!str_starts_with($candidateForCompare, $prefixForCompare)) {
            throw new ConfigurationFileException('The configuration file resolves outside its trusted base directory.');
        }

        return $candidate;
    }
}

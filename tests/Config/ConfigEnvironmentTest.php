<?php

declare(strict_types=1);

namespace GouveaTech\Core\Tests\Config;

use PHPUnit\Framework\TestCase;
use GouveaTech\Core\Config\ConfigFileLoader;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Core\Exception\ConfigurationFileException;
use GouveaTech\Core\Exception\ConfigurationFrozenException;
use GouveaTech\Core\Exception\InvalidConfigurationException;
use GouveaTech\Core\Exception\InvalidEnvironmentValueException;
use GouveaTech\Core\Exception\MissingConfigurationException;
use GouveaTech\Core\Exception\MissingEnvironmentVariableException;
use GouveaTech\Core\Exception\SensitiveDataSerializationException;

final class ConfigEnvironmentTest extends TestCase
{
    private function fixtures(): string
    {
        return dirname(__DIR__) . '/Fixtures/config';
    }

    public function testHierarchicalLookupDistinguishesNullFromMissing(): void
    {
        $config = new ConfigRepository([
            'app' => ['name' => 'demo', 'nullable' => null],
        ]);

        self::assertTrue($config->has('app.name'));
        self::assertTrue($config->has('app.nullable'));
        self::assertNull($config->get('app.nullable', 'fallback'));
        self::assertFalse($config->has('app.missing'));
        self::assertSame('fallback', $config->get('app.missing', 'fallback'));
        self::assertSame('demo', $config->string('app.name'));
    }

    public function testSourcePrecedenceDeepMergeAndListReplacementAreDeterministic(): void
    {
        $config = new ConfigRepository([
            'database' => ['host' => 'app.example.test', 'pool' => ['size' => 8]],
            'features' => ['application'],
        ]);
        $config->addSource('defaults', [
            'database' => ['host' => 'localhost', 'port' => 3306, 'pool' => ['enabled' => true]],
            'features' => ['default'],
        ], 10);
        $config->addSource('same-priority-first', ['ordered' => 'first'], 20);
        $config->addSource('same-priority-second', ['ordered' => 'second'], 20);

        self::assertSame('app.example.test', $config->get('database.host'));
        self::assertSame(3306, $config->get('database.port'));
        self::assertSame(['enabled' => true, 'size' => 8], $config->get('database.pool'));
        self::assertSame(['application'], $config->get('features'));
        self::assertSame('second', $config->get('ordered'));
    }

    public function testTrustedPhpAndJsonFilesLoadFromBaseAndEnvironment(): void
    {
        $config = new ConfigRepository();
        $config->loadPhp('base', $this->fixtures(), 'defaults.php', 10);
        $config->loadJson('override', $this->fixtures(), 'overrides.json', 20);
        $config->loadEnvironment('testing', $this->fixtures());

        self::assertSame('127.0.0.1', $config->get('database.host'));
        self::assertSame(3306, $config->get('database.port'));
        self::assertSame(['search'], $config->get('features'));
        self::assertSame('synthetic-test-app', $config->get('app.name'));
        self::assertTrue($config->get('app.debug'));
        self::assertSame('synthetic-secret', $config->get('database.password'));
    }

    public function testPathTraversalAndUnsupportedFilesAreRejected(): void
    {
        $loader = new ConfigFileLoader();
        try {
            $loader->php($this->fixtures(), '../config/defaults.php');
            self::fail('Parent path traversal must be rejected.');
        } catch (ConfigurationFileException) {
            self::assertTrue(true);
        }

        $this->expectException(ConfigurationFileException::class);
        $loader->json($this->fixtures(), 'defaults.php');
    }

    public function testConfigurationTypesRequiredKeysAndFreezeAreEnforced(): void
    {
        $config = new ConfigRepository(['service' => ['enabled' => true, 'port' => 8443]]);
        self::assertTrue($config->boolean('service.enabled'));
        self::assertSame(8443, $config->integer('service.port'));

        try {
            $config->integer('service.enabled');
            self::fail('Configuration types must not be coerced.');
        } catch (InvalidConfigurationException $failure) {
            self::assertStringNotContainsString('synthetic-secret', $failure->getMessage());
        }
        try {
            $config->requireValue('missing.key');
            self::fail('Missing required values must raise a specific exception.');
        } catch (MissingConfigurationException) {
            self::assertTrue(true);
        }

        $config->freeze();
        $this->expectException(ConfigurationFrozenException::class);
        $config->addSource('late', ['service' => ['port' => 9000]], 200);
    }

    public function testEnvironmentConversionsAreStrictAndSupportCustomNames(): void
    {
        $environment = new Environment([
            'APP_ENV' => 'Preview-Blue',
            'FEATURE_ON' => ' YES ',
            'FEATURE_OFF' => '0',
            'WORKER_COUNT' => '-12',
            'INVALID_BOOL' => 'enabled',
            'INVALID_INT' => '2.4',
        ]);

        self::assertSame('preview-blue', $environment->applicationName());
        self::assertTrue($environment->boolean('FEATURE_ON'));
        self::assertFalse($environment->boolean('FEATURE_OFF'));
        self::assertSame(-12, $environment->integer('WORKER_COUNT'));
        self::assertSame('fallback', $environment->get('MISSING', 'fallback'));
        self::assertSame(5, $environment->integer('MISSING_NUMBER', 5));

        try {
            $environment->boolean('INVALID_BOOL');
            self::fail('Unknown boolean strings must be rejected.');
        } catch (InvalidEnvironmentValueException) {
            self::assertTrue(true);
        }
        try {
            $environment->integer('INVALID_INT');
            self::fail('Decimal strings must not be converted to integers.');
        } catch (InvalidEnvironmentValueException) {
            self::assertTrue(true);
        }
        $this->expectException(MissingEnvironmentVariableException::class);
        $environment->require('MISSING');
    }

    public function testProcessEnvironmentRejectsNumericNamesAndRequestServerVariables(): void
    {
        $headerName = 'HTTP_X_GT_CORE_PROBE';
        $previousServerHeader = $_SERVER[$headerName] ?? null;
        $hadServerHeader = array_key_exists($headerName, $_SERVER);
        $previousEnvironmentHeader = $_ENV[$headerName] ?? null;
        $hadEnvironmentHeader = array_key_exists($headerName, $_ENV);
        $previousQueryString = $_SERVER['QUERY_STRING'] ?? null;
        $hadQueryString = array_key_exists('QUERY_STRING', $_SERVER);
        $previousHttpVariable = getenv($headerName);
        $previousNumericVariable = getenv('123');

        putenv($headerName . '=synthetic-client-header');
        putenv('123=synthetic-numeric-name');
        $_ENV[$headerName] = 'synthetic-client-header';
        $_SERVER[$headerName] = 'synthetic-client-header';
        $_SERVER['QUERY_STRING'] = 'synthetic-client-query';

        try {
            $environment = Environment::fromProcess();
            self::assertNull($environment->get($headerName));
            self::assertNull($environment->get('QUERY_STRING'));
            self::assertFalse($environment->has('123'));
        } finally {
            $previousHttpVariable === false
                ? putenv($headerName)
                : putenv($headerName . '=' . $previousHttpVariable);
            $previousNumericVariable === false
                ? putenv('123')
                : putenv('123=' . $previousNumericVariable);
            if ($hadServerHeader) {
                $_SERVER[$headerName] = $previousServerHeader;
            } else {
                unset($_SERVER[$headerName]);
            }
            if ($hadEnvironmentHeader) {
                $_ENV[$headerName] = $previousEnvironmentHeader;
            } else {
                unset($_ENV[$headerName]);
            }
            if ($hadQueryString) {
                $_SERVER['QUERY_STRING'] = $previousQueryString;
            } else {
                unset($_SERVER['QUERY_STRING']);
            }
        }
    }

    public function testDefaultEnvironmentAndSecretSafeExceptions(): void
    {
        $environment = new Environment(['API_KEY' => 'synthetic-secret-value']);
        self::assertTrue($environment->isProduction());
        try {
            serialize($environment);
            self::fail('Environment values must not be serialized.');
        } catch (SensitiveDataSerializationException $failure) {
            self::assertStringNotContainsString('synthetic-secret-value', $failure->getMessage());
        }

        $config = new ConfigRepository();
        try {
            $config->requireValue('credentials.password');
            self::fail('Missing configuration must fail.');
        } catch (MissingConfigurationException $failure) {
            self::assertStringNotContainsString('synthetic-secret-value', $failure->getMessage());
        }
        try {
            serialize($config);
            self::fail('Configuration repositories must not be serialized.');
        } catch (SensitiveDataSerializationException $failure) {
            self::assertStringNotContainsString('synthetic-secret-value', $failure->getMessage());
        }
    }
}

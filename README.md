# GouveaTech Core

The modular application kernel of the GouveaTech PHP Framework. GT Core provides dependency injection, configuration, service providers, module management, and application lifecycle orchestration.

> **Release status:** the `0.1.0` implementation candidate is awaiting an independent review before it can be tagged or released.

## Requirements

- PHP 8.1 through 8.5.
- Composer 2.
- `psr/container` 2.x, the only runtime package dependency.

The package remains compatible with PHP 8.1 for existing deployments. PHP 8.1 no longer receives upstream security fixes. For new production applications, use PHP 8.5 or another currently supported PHP branch after confirming that the selected GT Core version supports it. The current CI matrix validates through PHP 8.5.

## Install

After the package is published to Packagist:

```sh
composer require gouveatech/core
```

## Start an application

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Lifecycle\WorkUnitType;

$container = new Container();
$container->bind(ReportFormatter::class);

$application = new Application(
    new ConfigRepository(['app' => ['name' => 'reports']]),
    $container,
);
$application->boot();

$application->run(WorkUnitType::CLI_COMMAND, static function () use ($application): void {
    $formatter = $application->container()->get(ReportFormatter::class);
    // Use the formatter for this command.
});

$application->shutdown();
```

Applications register modules and providers before `boot()`. Providers first register their services; only after every provider has registered does the kernel call provider `boot()` methods. The container and configuration are frozen for the running application.

## Dependency injection

The container implements PSR-11. An entry must be explicitly registered at the top level, so an arbitrary class name received from HTTP, CLI, or another external source is never instantiated simply because the class exists.

```php
$container->bind(PaymentGateway::class, HttpPaymentGateway::class, Lifetime::SINGLETON);
$container->factory(Clock::class, static fn (): Clock => new SystemClock(), Lifetime::SINGLETON);
$container->instance('app.locale', 'pt_BR');
$container->alias('payments', PaymentGateway::class);
$container->autowire(InvoiceService::class);
```

Constructor class dependencies can be autowired recursively. Scalar and other built-in parameters must be supplied by name in the definition, or have a PHP default. See [Container](docs/CONTAINER.md) for lifetimes, replacement rules, and error handling.

## Modules and providers

Modules are registered as objects by the host application. Each module declares metadata, dependency constraints, its configuration, and provider instances. GT Core checks dependency versions, rejects missing requirements and cycles, then initializes modules in a stable topological order. Composer remains responsible for downloading packages; GT Core does not discover arbitrary classes or download code at runtime.

```php
$application->addModule(new BillingModule());
$application->registerProvider(new LoggingProvider());
$application->boot();
```

See [Modules](docs/MODULES.md) and [Lifecycle](docs/LIFECYCLE.md).

## Work units and scoped services

Use `Application::run()` for each request, command, job, or other unit of work. Scoped services are cached only within that call and are discarded in `finally`. A Fiber has its own scope stack; it does not inherit its creator's scoped instances. Pass required context explicitly into a Fiber. Work-unit scope does not authenticate a user or isolate tenant data.

```php
$application->run(WorkUnitType::JOB, function (ExecutionScope $scope) use ($application): void {
    $job = $application->container()->get(ImportJob::class);
    $job->run();
});
```

See [Lifecycle](docs/LIFECYCLE.md) for cleanup behavior and failure handling.

## Independent integration demo

The [integration consumer](examples/integration/) installs GT Core from its local Composer path and installs the published Validator, Money, Multitenant, and QR Code packages by their exact Packagist versions. It demonstrates each library through an explicit service provider and runs as a CLI application:

```sh
cd examples/integration
composer install
php bin/demo.php
```

The demo uses synthetic values and creates no database or web interface.

## Quality checks

```sh
composer install
composer validate --strict
composer lint
composer test
composer analyse
composer audit
```

GitHub Actions runs the checks on Linux and Windows for PHP 8.1 through 8.5 and runs the independent package integration demo.

## Security

Read [Security Policy](SECURITY.md) and [Threat Model](docs/THREAT-MODEL.md). GT Core is an application foundation. It does not make an application secure by itself and does not replace authentication, authorization, input validation, tenant isolation, or operational controls.

## License

MIT. See [LICENSE](LICENSE).

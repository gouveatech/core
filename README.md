# GouveaTech Core

[![CI](https://github.com/gouveatech/core/actions/workflows/ci.yml/badge.svg)](https://github.com/gouveatech/core/actions/workflows/ci.yml)
[![License: source-available](https://img.shields.io/badge/license-source--available-orange.svg)](LICENSE)

The modular application kernel of the GouveaTech PHP Framework. Core provides a PSR-11 dependency container, typed configuration, explicit service-provider and module registration, and application lifecycle orchestration.

`0.1.0` is the first public stable release. The package is pre-1.0; public APIs may change in a future minor release.

## Requirements

- PHP 8.1 through 8.5.
- Composer 2.
- Runtime dependency: `psr/container` 2.x.
- License: source-available; see [LICENSE](LICENSE).

## Installation

```sh
composer require gouveatech/core:0.1.0
```

## Start an application

The following uses the package's application, configuration, container, and work-unit APIs:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Lifecycle\WorkUnitType;

$container = new Container();
$container->instance('app.locale', 'en');

$application = new Application(
    new ConfigRepository(['app' => ['name' => 'reports']]),
    $container,
);
$application->boot();

$application->run(WorkUnitType::CLI_COMMAND, static function () use ($application): void {
    $name = $application->configuration()->get('app.name');
    $locale = $application->container()->get('app.locale');
    echo $name . ' (' . $locale . ')' . PHP_EOL;
});

$application->shutdown();
```

Create a new `Application` for each application process. Register modules and providers before `boot()`. The kernel registers every provider before it calls provider `boot()` methods, then freezes the container and configuration for the running application. See [Lifecycle](docs/LIFECYCLE.md), [Container](docs/CONTAINER.md), [Configuration](docs/CONFIGURATION.md), and [Modules](docs/MODULES.md) for the complete contracts.

## Dependency injection

Core implements PSR-11. Top-level entries must be registered explicitly; resolving an unknown class name does not instantiate it automatically.

```php
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Config\ConfigRepository;

$container = new Container();
$container->bind(ConfigRepository::class, lifetime: Lifetime::SINGLETON);
$container->alias('configuration', ConfigRepository::class);
$config = $container->get('configuration');
```

When a registered class is resolved, class-typed constructor dependencies can be autowired recursively. Register interface bindings and supply required scalar constructor values explicitly. Transient, singleton, and scoped lifetimes are available. A scoped service can be resolved only inside an active `Application::run()` or `Container::runInScope()` call. See [Container](docs/CONTAINER.md) for replacement, circular-dependency, and cleanup behavior.

## Modules, providers, and configuration

The host application passes module objects and provider instances to Core. Modules declare metadata, version requirements, configuration, and providers. Core checks dependency constraints and cycles, then orders modules and providers deterministically. Composer remains responsible for downloading packages and resolving package versions; Core does not scan for or load arbitrary classes at runtime. See [Modules](docs/MODULES.md) for provider registration and ordering.

`ConfigRepository` merges explicitly supplied application, module, trusted-file, and selected environment values by priority. PHP configuration files are executable code and must be trusted. Core does not load `.env` files or copy every process variable into configuration. See [Modules](docs/MODULES.md) and [Configuration](docs/CONFIGURATION.md).

## Work units and Fibers

Wrap each request, command, job, or persistent-worker iteration in `Application::run()`. Scoped instances and deferred cleanup belong to that work unit and are closed when it finishes. Each Fiber has a separate scope stack; a Fiber does not inherit the scope of its creator. Pass the required context explicitly and start a work unit inside the Fiber.

Work-unit scopes manage object lifetime. They do not authenticate users, authorize operations, or isolate tenant data. See [Lifecycle](docs/LIFECYCLE.md) for shutdown, cleanup failures, and Fiber handling.

## Integration example

The repository includes a runnable CLI consumer demonstrating integration with GouveaTech Validator, Money, Multitenant, and QR Code packages:

```sh
cd examples/integration
composer install
php bin/demo.php
```

It uses synthetic values and requires no database or web server. Its Composer configuration uses the Core source tree as a path repository while resolving the four companion libraries by their published versions. It is an integration example, not a substitute for installing the public Core package from Packagist.

## Known contracts and limitations

- Module constraints support one semantic-version constraint at a time (`*`, exact, caret, tilde, or one comparison operator). Compound Composer constraints and package resolution belong to Composer. Direct version matching has known edge cases for strings outside SemVer; see [Modules](docs/MODULES.md).
- The singleton captive-dependency guard cannot inspect references retained by host code or every factory-created object graph. A singleton factory can bypass the guard by reading `currentScope()` directly; do not retain scoped services in singletons or pass them between Fibers.
- If the process environment exposes request-derived values under names such as `REDIRECT_HTTP_AUTHORIZATION` or `QUERY_STRING`, `Environment::fromProcess()` does not filter those names. Map only reviewed environment settings; never treat request data as trusted configuration.
- Cleanup callbacks run during scope closure. When explicitly calling `closeFiberScopes()`, callbacks must not start work scopes or resolve scoped services. Failures during automatic Fiber destruction cannot always be reported; close Fiber scopes explicitly when the caller must observe cleanup errors.
- A disposable singleton object registered under multiple IDs can be closed once per registration. Make `DisposableInterface::close()` idempotent.
- Core does not cancel native Fibers or provide a scheduler. Closing a Fiber's scopes releases scoped resources but does not stop that Fiber from running.
- Scope boundaries are not authentication, authorization, or multi-tenant isolation. Applications must enforce those policies at their own service and persistence boundaries.

### Future improvements

The following non-blocking SemVer parsing improvements are not included in `0.1.0`:

- Reject or explicitly handle versions outside SemVer in direct version matching.
- Anchor module version validation strictly at the end of the input.
- Accept `+build` metadata on a lower-bound version constraint.

## Quality checks

```sh
composer install
composer check
composer validate --strict
composer audit --locked
```

The CI matrix runs on Linux and Windows with PHP 8.1 through 8.5. It validates package metadata, lint, unit tests, PHPStan, and Composer security advisories, and runs the integration example.

## Security

Read the [Security Policy](SECURITY.md) and [Threat Model](docs/THREAT-MODEL.md). Core is an application foundation; it does not make an application secure by itself or replace authentication, authorization, input validation, tenant isolation, or operational controls.

## License

Version `0.2.0` is source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where Core contributes substantially to product value. Selling or hosting Core itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published `v0.1.0` release remains under its original MIT terms. This is not an OSI-approved Open Source license. See [LICENSE](LICENSE).

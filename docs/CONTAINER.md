# Dependency Container

`GouveaTech\Core\Container\Container` implements PSR-11 and uses the official `psr/container` package.

## Register entries

```php
$container->bind(LoggerInterface::class, StreamLogger::class, Lifetime::SINGLETON);
$container->factory(ConnectionPool::class, static fn (Container $container): ConnectionPool => new ConnectionPool(), Lifetime::SINGLETON);
$container->instance('app.locale', 'pt_BR');
$container->alias('logger', LoggerInterface::class);
$container->autowire(ReportService::class);
```

Top-level IDs are explicit. An unknown ID, including an unregistered class name, produces a PSR-11 not-found exception. When resolving an explicitly registered class, class-typed constructor dependencies can be autowired recursively. Interfaces need a binding. Built-in scalar parameters need an explicit value by parameter name or a PHP default. Variadic values must be supplied as a list.

Union parameters with multiple resolvable classes and intersection parameters without an explicit value are rejected as ambiguous. Abstract classes, missing required parameters, invalid bindings, circular dependencies, and alias cycles have dedicated exceptions.

## Lifetimes

| Lifetime | Cache boundary | Example |
|---|---|---|
| Transient | New instance on every resolution | Stateless adapters |
| Singleton | One instance for the container lifetime | Immutable catalogs |
| Scoped | One instance for one active execution scope | Request/job context |

Scoped entries can only be resolved inside `Container::runInScope()` or `Application::run()`. They are disposed at scope end if they implement `DisposableInterface`; callers can also register cleanup with `ExecutionScope::defer()`.

While a singleton is being constructed, resolving any scoped entry in that same Fiber throws `CaptiveDependencyException`. This runtime check also covers nested resolutions through autowiring, transient services, aliases, and factories. The singleton is not cached after this failure, so a later worker iteration can retry safely. Separate Fibers keep independent scopes and resolution state; an unrelated Fiber can continue its own scoped work while another Fiber constructs a singleton.

The container cannot inspect arbitrary object graphs or infer that a factory-created child Fiber belongs to its caller. Do not inject a scoped object into an externally created instance, pass scoped objects across Fiber boundaries, or have a singleton factory return a scoped object resolved in a separately spawned Fiber. The host application remains responsible for references retained outside container resolution.

## Replacing definitions

Duplicate IDs are rejected by default. Before bootstrap, callers may explicitly replace an unresolved definition with `replace()`. Replacing a resolved singleton or instance is rejected because existing references cannot be updated safely. An instance supplied as the replacement is tracked for disposal when the container closes. `freeze()` prevents all further definition and alias changes; the kernel freezes the container after every provider has completed `register()` and before any provider `boot()` runs.

## Scope and concurrency

The active scope and circular-resolution stack are local to the current Fiber. A Fiber does not inherit its creator's scope. Container definitions and singleton instances remain process-level; use scoped services for per-work-unit state. Resolving a singleton concurrently while another Fiber is creating it fails clearly rather than returning duplicate instances.

`inspect()` reports IDs, kinds, lifetimes, target class names, and parameter names. It deliberately omits configured parameter values. Container state is not a serialization format.

# Application Lifecycle

## States

`ApplicationState` exposes `created`, `bootstrapping`, `running`, `stopping`, `stopped`, and `failed`.

Bootstrap may run once. Modules and providers are registered while the application is `created`. `run()` is available only in `running`. Shutdown waits for active work units, runs provider shutdown in reverse order, closes singleton resources, and becomes `stopped`. A completed shutdown is idempotent.

## Partial bootstrap failure

On module validation, provider registration, or provider boot failure, the kernel enters `failed`. It freezes the container, attempts reverse-order shutdown for every provider whose boot began, closes singleton resources, and throws `BootstrapException`. The original failure is preserved as `getPrevious()`. A failed application cannot be restarted; construct a new application with fresh definitions.

Providers should keep `register()` declarative. Acquire long-lived resources during `boot()` and make `shutdown()` safe after partial boot.

## Work units

Wrap each request, CLI command, job, persistent worker iteration, or test operation in `Application::run()`:

```php
$application->run(WorkUnitType::JOB, static function (ExecutionScope $scope) use ($application): void {
    $application->container()->get(SendDigestJob::class)->handle();
}, 'daily-digest');
```

Every call creates a new scoped cache. The scope runs registered cleanup actions in reverse order in `finally`, even if the operation throws. All cleanup actions are attempted. If both work and cleanup fail, `ScopeCleanupException` carries the work failure and cleanup failures.

## Fibers and persistent workers

The scope stack is held separately for the main execution and each active Fiber. Starting a Fiber does not copy the creator's scope. Start work explicitly in the Fiber and pass only the context it needs. Each worker job should call `run()` independently; singleton and transient services remain container-level choices and may retain state by design.

Work-unit boundaries do not authenticate users, authorize operations, or enforce tenant ownership. Application code must use the appropriate identity and tenant libraries and protect persistence queries separately.

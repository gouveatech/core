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

Every call creates a new scoped cache. The scope runs registered cleanup actions in reverse order in `finally`, even if the operation throws or a suspended Fiber is destroyed. All cleanup actions are attempted. If both work and cleanup fail, `ScopeCleanupException` carries the work failure and cleanup failures.

## Fibers and persistent workers

The scope stack is held separately for the main execution and each active Fiber. Starting a Fiber does not copy the creator's scope. Start work explicitly in the Fiber and pass only the context it needs. Each worker job should call `run()` independently; singleton and transient services remain container-level choices and may retain state by design.

Destroying an unreachable suspended Fiber runs the `finally` block, but this depends on when PHP releases the last reference. If an external reference keeps a suspended Fiber alive, its scope remains open. The owner can call `$application->container()->closeFiberScopes($fiber)` to run its cleanup callbacks and release scoped resources immediately. Cleanup runs for all nested scopes, from inner to outer. This operation does not terminate the native Fiber: treat it as cancelled, do not resume work that expects its old scope, and expect a scoped lookup after an accidental resume to fail. The container cannot cancel a Fiber hidden from its owner or control external references to scoped objects. Cleanup callbacks should not suspend.

Cleanup failures during automatic Fiber destruction cannot be reported to the caller reliably; explicitly call `closeFiberScopes()` while retaining the Fiber when those failures must be observed. During that explicit cleanup, callbacks should not start new work scopes or resolve new scoped services. The API closes resources and reports cleanup errors, but it does not provide Fiber cancellation or scheduler integration.

Work-unit boundaries do not authenticate users, authorize operations, or enforce tenant ownership. Application code must use the appropriate identity and tenant libraries and protect persistence queries separately.

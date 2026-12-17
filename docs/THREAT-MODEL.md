# Threat Model

## Scope

This model covers the GT Core package boundary. It does not claim that the kernel secures the application that uses it.

## Assets

- Configuration and environment values, which may include secrets.
- Service definitions and objects with open resources.
- Per-request, per-job, per-worker, and per-Fiber scoped instances.
- Module and provider initialization order.

## Trust boundaries

- The host application chooses which modules, providers, service IDs, and configuration sources to register.
- PHP configuration files are executable trusted code. JSON files are data and are parsed without evaluation.
- Composer is the package installation boundary. GT Core does not download modules at runtime.
- Environment values are read explicitly through `Environment`; the application decides which values become configuration.
- External input is untrusted. It must not be used directly as a service class name, module ID, or configuration file path.

## Threats and controls

| Threat | Control | Residual risk |
|---|---|---|
| Arbitrary class instantiation from user input | Top-level container IDs must be registered; class dependencies come from PHP constructor types in host code. | Host providers can still register unsafe factories. |
| Untrusted configuration execution or path traversal | PHP loader requires trusted files under a canonical base directory; JSON is decoded; traversal and symlink escapes are rejected. | A trusted PHP config file can execute any code available to the process. |
| Secret leakage through diagnostics or serialization | Exceptions do not include values; config/environment runtime state refuses serialization; definition inspection omits parameter values. | Application code can intentionally read and print a secret. |
| Circular service or provider dependencies | Resolution stacks, provider dependency checks, and explicit exceptions. | A factory can implement its own unbounded recursion outside container IDs. |
| State reuse between sequential requests/jobs | New scoped cache per `Application::run()` and deterministic `finally` cleanup. | Transient/singleton services may deliberately retain mutable state. |
| Context leakage across Fibers | Scope and resolution stacks are stored per Fiber; a new Fiber inherits no scope. | Host code can copy context into a Fiber without authorization checks. |
| Singleton retains a scoped service | Scoped resolution is rejected while a singleton is being constructed in that same Fiber, including nested factory and autowiring paths. | The container cannot infer ownership across Fibers spawned by host factories, inspect externally supplied object graphs, or control references kept by host code. |
| Abandoned suspended Fiber retains work resources | Scope cleanup runs in `finally`; owners can explicitly close scopes of a still-referenced suspended Fiber. | Explicit closure does not terminate the Fiber; the owner must treat it as cancelled and avoid resuming work that requires its scope. |
| Partial bootstrap leaves resources open | Bootstrap failure triggers reverse shutdown for providers whose boot began and container resource cleanup. | Cleanup can itself fail; the original bootstrap failure remains primary. |
| Unapproved module execution | Modules and provider instances are explicitly supplied by the host; no directory scanning. | A host that registers an untrusted module has already crossed the trust boundary. |
| Tenant data crossed between work units | Scoped services are isolated by execution scope. | A work scope is not tenant authorization or data isolation; use a dedicated tenancy library and enforce ownership in persistence. |

## Operational guidance

- Keep PHP configuration files in trusted, reviewed application directories.
- Do not pass user-controlled class names or file paths to registration APIs.
- Register only modules and providers supplied by trusted Composer packages or application code.
- Prefer an upstream-supported PHP version for production. PHP 8.1 remains a compatibility target, not a security recommendation.
- Review application-specific authorization, tenant isolation, storage, logging, and secret handling separately.

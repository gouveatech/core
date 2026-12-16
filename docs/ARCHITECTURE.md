# Architecture

GT Core is a package-level application kernel. It composes services and controls application lifetime without owning HTTP, persistence, authentication, tenant selection, or a user interface.

## Components

| Component | Responsibility |
|---|---|
| `Application` | Composition root; accepts config, container, and environment; registers modules/providers before bootstrap; exposes work units and shutdown. |
| `Kernel` | Enforces lifecycle states and the module, provider-register, provider-boot, and shutdown order. |
| `Container` | PSR-11 lookup, explicit definitions, autowiring, lifetimes, aliases, and Fiber-local resolution-cycle tracking. |
| `ConfigRepository` | Hierarchical values, stable source precedence, trusted file loading, and freeze after bootstrap. |
| `Environment` | Explicit process-variable view with strict conversions and no implicit secret serialization. |
| `ModuleRegistry` | Validates declared module versions and dependencies, then computes deterministic initialization order. |
| `ProviderRegistry` | Validates provider IDs and requirements, then computes deterministic register and boot order. |
| `ExecutionScope` | Holds scoped service instances and reverse-order cleanup for one work unit. |

## Dependencies and public boundaries

The only runtime dependency is the official `psr/container` package. GT Core implements PSR-11 without vendoring PSR interfaces. Composer installs modules; modules and their providers are supplied explicitly by the application. No provider or module is discovered by scanning arbitrary directories.

The container resolves an ID only when that ID was registered, is an alias to a registered ID, or is a constructor dependency of a class the host explicitly autowired. It never treats an arbitrary top-level `get()` string as a class name.

## Bootstrap order

1. Validate all module metadata, dependency versions, and core compatibility.
2. Topologically order modules, using registration order to break ties.
3. Add module configuration at priority 25.
4. Freeze configuration sources.
5. Collect and order all explicitly declared providers.
6. Run `register()` on every provider.
7. Freeze container definitions.
8. Run `boot()` on providers in the same order.
9. Mark the application running.

If bootstrap fails, the application enters `FAILED`, attempts reverse-order provider shutdown for providers whose boot began, closes singleton resources, and rethrows a `BootstrapException` with the original failure as its previous exception. The partially initialized application cannot be booted again.

## Runtime order

The host calls `Application::run()` once for each work unit. Each call creates a new execution scope; scoped services are cached in that scope and closed in reverse registration order in `finally`. A Fiber has its own scope stack, and a child Fiber receives no ambient context from its creator. The host must pass required context explicitly.

## Deliberate limits

- Module version constraints support `*`, exact versions, caret, tilde, and single comparison operators. Compound Composer expressions are not interpreted.
- GT Core does not install, download, or update packages.
- There is no global container, ambient tenant, HTTP kernel, database layer, authentication system, or secret manager.
- PHP 8.1–8.5 are the initial tested compatibility range.

See [Threat Model](THREAT-MODEL.md), [Container](CONTAINER.md), [Modules](MODULES.md), and [Lifecycle](LIFECYCLE.md).

# Modules and Service Providers

## Explicit module contract

An application supplies each module object directly. A module returns:

- `ModuleMetadata`: unique lowercase ID, semantic version, module requirements, and supported GT Core version constraint.
- An associative configuration map.
- Explicit provider instances.

```php
final class BillingModule implements Module
{
    public function metadata(): ModuleMetadata
    {
        return new ModuleMetadata('billing', '1.2.0', ['money' => '^0.1.0'], '^0.1.0');
    }

    public function configuration(): array { return ['billing' => ['enabled' => true]]; }

    public function providers(): array { return [new BillingProvider()]; }
}
```

## Version constraints

The initial implementation accepts one constraint at a time: `*`, an exact semantic version, `^x.y.z`, `~x.y.z`, or one of `>=`, `<=`, `>`, and `<` followed by a semantic version. Caret and tilde upper bounds exclude prereleases of the next boundary version (for example, `^1.0.0` excludes `2.0.0-beta`). Compound Composer expressions are intentionally left to Composer; the module registry does not resolve package versions.

## Ordering and failures

The registry rejects duplicate IDs, missing dependencies, unsupported dependency versions, unsupported core versions, and dependency cycles. It returns a stable topological order, keeping registration order among modules whose requirements are already satisfied.

## Providers

`ServiceProvider` instances are declared by the application or module. Each provider has an ID, explicit provider dependencies, and `register`, `boot`, and `shutdown` phases. IDs must be unique; missing provider requirements and cycles fail bootstrap.

The kernel invokes `register()` for all providers before invoking any `boot()`. Provider boot follows provider dependencies and module dependencies, including transitively through modules that declare no providers of their own. Shutdown follows reverse boot order. A provider whose `boot()` begins is included in best-effort cleanup if it throws.

There is no unrestricted directory scan, class-name discovery, package download, or alternate package manager. Composer remains responsible for package installation and version solving.

# Contributing

## Development setup

1. Install PHP 8.1–8.5 and Composer 2.
2. Run `composer install` from the repository root.
3. Run `composer check` before proposing a change.
4. For package integrations, run `composer install` and `php bin/demo.php` from `examples/integration/`.

## Project boundaries

- Keep runtime dependencies limited to `psr/container` unless a documented technical need is approved.
- Do not add framework-specific behavior to the core kernel.
- Do not introduce automatic module discovery, package downloads, telemetry, or global service locators.
- Preserve explicit module, provider, and service registration.
- Use synthetic data in tests and demos.
- Keep PHP 8.1 syntax compatibility and verify the full CI matrix.
- Document public contracts, lifecycle behavior, error cases, and security boundaries.

## Pull requests

Describe the user-visible behavior, the tests run, any compatibility impact, and any limitation that remains. Add tests for success and failure paths. Do not include real credentials, customer data, or generated vendor files.

## Authorship

This repository follows the GouveaTech authorship policy. Commits must use the repository's approved human identity and must not contain AI co-authorship or sign-off trailers.

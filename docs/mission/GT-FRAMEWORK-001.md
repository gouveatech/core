# GT-FRAMEWORK-001 — GT Core implementation

## Scope

Build the standalone `gouveatech/core` package in this directory, implement its modular kernel, provide an independent CLI consumer, and prepare a `0.1.0` release candidate. The release tag is gated on an independent review by Claudinho.

## Implementation summary

Implemented the standalone `gouveatech/core` package at v0.1.0 source level. The kernel now provides a PSR-11 container, hierarchical configuration, process environment access, explicit module/provider registration, bootstrap and shutdown states, execution scopes, and Fiber-local context. The independent CLI consumer demonstrates the core outside its package root.

## Public architecture and contracts

Public contracts include `Application`, `Kernel`, `Container`, `Definition`, `Lifetime`, `ConfigRepository`, `ConfigFileLoader`, `Environment`, `Module`, `ModuleMetadata`, `ServiceProvider`, `ExecutionScope`, `WorkUnitType`, `DisposableInterface`, and typed lifecycle/configuration/container exceptions. Module constraints use a documented semver subset. Configuration, environment, container, definitions, and execution scopes refuse serialization where runtime state may contain secrets or live resources.

## Dependencies and package integrations

Runtime requirements are PHP `>=8.1 <8.6` and `psr/container:^2.0`; the lock resolved `psr/container` 2.0.2. Development requirements are PHPUnit 10.5.67 and PHPStan 2.4.0. No framework runtime dependency was added.

The isolated Composer consumer installed these exact official Packagist versions: `gouveatech/validator` 0.1.0, `gouveatech/money` 0.1.0, `gouveatech/multitenant` 0.1.0, and `gouveatech/qrcode` 0.1.0. Each package is registered by an explicit provider and exercised by the CLI demo. No library implementation was changed. Packagist returned HTTP 404 for `gouveatech/core`; its registration remains deferred until after the independent review and release gate.

## Tests and quality checks

- `composer validate --strict`: passed for the core package.
- `composer check`: passed; 73 project PHP files linted, 32 PHPUnit tests passed with 112 assertions, and PHPStan level `max` reported no errors.
- `composer audit --locked`: no advisories in the core lock or the independent integration consumer lock.
- CLI integration output: Validator passed; Money returned `39.80` BRL; the synthetic tenant ID was `synthetic-tenant`; QR Code returned an SVG prefix; application config loaded as expected.
- The local runtime is PHP 8.5.13. The first GitHub Actions run failed to install the lock on PHP 8.1 and 8.2 because PHPUnit 12 requires PHP `>=8.3`. PHPUnit is now constrained to `^10.5`, with 10.5.67 locked; `composer check` passed again locally with 32 tests and 112 assertions. Corrected GitHub Actions run 2 passed all 10 PHP 8.1–8.5 Linux/Windows jobs and the independent integration job.

## CI, audits, and repository publication

The public repository `https://github.com/gouveatech/core` was created with the official description. Topics were applied, private vulnerability reporting was enabled, the MIT license file is included, and GitHub Actions is configured for Linux and Windows on PHP 8.1 through 8.5 plus the independent integration job. Git Guard is installed locally; `commit-msg`, `pre-commit`, and `pre-push` report `ok`.

GouveaTech Code Audit scan passed with zero findings across 95 files before the implementation commit and zero findings across the two compatibility-change files. Git Guard reports `commit-msg`, `pre-commit`, and `pre-push` as `ok`. The compatibility fix is published in commit `5c8f8b14880749189e673e454ebe6cec5c9531b3`; its pre-push authorship audit checked one commit and found zero findings. GitHub Actions run 2 passed all 11 jobs. Composer audit on the updated lock found no advisories.

## Limitations and deferred release gate

Only PHP 8.5.13 was available locally. The remaining PHP and operating-system matrix runs in GitHub Actions. The Composer package is not registered and the package release is not tagged. No `v0.1.0` tag or release may be created before Claudinho's independent review.

## Candidate commit

The implementation candidate commit is `b2f717d2257935179c6494d668bccaa19825c875`; the compatibility fix is `5c8f8b14880749189e673e454ebe6cec5c9531b3`. Both are published. The package is not tagged or released. No `v0.1.0` tag or release may be created before Claudinho's independent review.

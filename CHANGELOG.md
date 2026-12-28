# Changelog

Notable changes to GouveaTech Core are recorded here.

## 0.2.3 - 2026-12-28

- Copyright notice corrected to the rights holder: Angelo Gouvêa Alves da Silva. License terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## 0.2.2 - 2026-12-28

- `LICENSE` now names this release among the versions it applies to. The license terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## 0.2.1 - 2026-12-28

- Correct English and Portuguese README installation guidance to select the source-available 0.2 series.

## 0.2.0 - 2026-12-27

- Apply the approved GouveaTech source-available license terms. The published v0.1.0 release remains under MIT.
- No PHP API or runtime requirements changed.

## 0.1.0 - 2026-12-17

The first public release of the GouveaTech PHP Framework application kernel.

- Add a PSR-11 dependency container with explicit registration, constructor autowiring, aliases, factories, and transient, singleton, and scoped lifetimes.
- Add typed hierarchical configuration, trusted PHP and JSON sources, environment overlays, strict environment conversions, and secret-safe runtime state.
- Add application bootstrap, ordered service-provider phases, module dependency and version-constraint validation, and deterministic shutdown.
- Add Fiber-local work-unit scopes and cleanup callbacks for request, command, job, and persistent-worker lifecycles.
- Add a runnable CLI integration example for GouveaTech Validator, Money, Multitenant, and QR Code.
- Validate package metadata, lint, unit tests, PHPStan, and Composer advisories in Linux and Windows CI across PHP 8.1 through 8.5.

### Known limitations and future improvements

Core does not provide authentication, authorization, tenant isolation, package discovery or downloading, Fiber scheduling, or `.env` loading. See the README and linked contract documents for behavior and operational limits.

The following non-blocking SemVer handling improvements remain future work and are not implemented in this release:

- Reject or explicitly handle versions outside SemVer in direct version matching.
- Anchor module version validation strictly at the end of the input.
- Accept `+build` metadata on a lower-bound version constraint.

# Security Policy

## Supported versions

Only the latest release line is supported for security fixes. The initial release line is `0.1.x`.

## Reporting a vulnerability

Please use GitHub's private vulnerability reporting for this repository: <https://github.com/gouveatech/core/security/advisories/new>. Do not open a public issue containing exploit details or sensitive information.

Private vulnerability reporting must be enabled in the repository's GitHub security settings before the first public release. If it is unavailable, contact the GouveaTech security maintainers through the organization profile and request a private channel.

## Scope

GT Core does not provide authentication, authorization, HTTP request handling, database access, tenant isolation, or secret storage. Its container and lifecycle controls reduce specific classes of accidental state leakage but do not replace application security review.

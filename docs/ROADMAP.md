# Roadmap

This roadmap preserves the boundary between the kernel, optional modules, and the future integrated distribution. It is directional and does not promise a release date.

## Core

- Stabilize the `0.1.x` contracts through independent review and real Composer installation.
- Improve compatibility tests as new supported PHP branches are adopted.
- Evolve container, configuration, provider, module, and lifecycle contracts only with migration notes.

## Optional modules

Future modules can integrate Web, Data, Security, SaaS, Automation, AI, and DevTools capabilities. They remain separately installable Composer packages and must not become mandatory dependencies of GT Core.

## Integrated distribution

The future package name `gouveatech/framework` is reserved for a curated distribution of Core and selected modules. GT Core will not become a package manager or download modules in application runtime.

## Outside the kernel

HTTP routing, persistence, authorization, tenant isolation, frontend rendering, and framework-wide defaults belong in focused modules or the consuming application. Any future addition to the kernel must preserve low coupling and testability.

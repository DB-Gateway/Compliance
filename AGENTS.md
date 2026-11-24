# GW-CMS Agent Guide

Laravel 12 Compliance Management System shell built on the GW-IRMS stack and Gateway design system. Inspect relevant source and tests before making changes; documentation provides context, not proof of current runtime behavior.

## Reference Documents

- `docs/agent/architecture.md`: module boundaries, auth flow, and extension points.
- `docs/agent/business-rules.md`: active shell rules and pending compliance business-rule slots.
- `docs/agent/environment.md`: local XAMPP PHP, MySQL, Vite, and test commands.
- `DESIGN.md`: canonical Gateway design tokens, `<x-ui.*>` primitives, icons, and layout conventions.
- `docs/specs/_template.md`: template for specifying upcoming compliance workflows before implementation.

## Implementation Rules

- Enforce authentication, account-status checks, role authorization, and validation server-side.
- Keep new compliance modules behind feature gates in `config/compliance.php` until domain business rules are approved.
- Preserve organization master data isolation, CSRF protections, session revocation on password changes, and auditability.
- Keep pages simple, uncluttered, and built with `<x-ui.*>` and `<x-icons.*>` components.
- Never run destructive database commands against unidentified or shared databases; keep PHPUnit tests on in-memory SQLite (`phpunit.xml`).

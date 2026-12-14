# GW-CMS Agent Guide

Laravel 12 Compliance Management System shell built on the GW-IRMS stack and Gateway design system. Inspect relevant source and tests before making changes; documentation provides context, not proof of current runtime behavior.

## Reference Documents

- `docs/agent/architecture.md`: module boundaries and on-demand workflow map. For screen changes, search the exact field label within the matching workspace first.
- `docs/agent/business-rules.md`: active shell rules and pending compliance business-rule slots.
- `docs/agent/environment.md`: local XAMPP PHP, MySQL, Vite, and test commands.
- `DESIGN.md`: canonical Gateway design tokens, `<x-ui.*>` primitives, icons, and layout conventions.
- `docs/specs/_template.md`: template for specifying upcoming compliance workflows before implementation.

## Workflow

- Use spec-driven development (SDD) and test-driven development (TDD) for functional work under the existing specification and test conventions.
- Use [Frontend Prototype Mode](docs/agent/frontend-prototype-mode.md) with `@Product Design` for UI-only exploration, mockups, and interactive prototypes. Return to SDD and TDD when implementing production behavior or integrating the backend.

## Desktop Frontend

- GW-CMS is a desktop web application. Design, implement, and verify the frontend at desktop browser widths. Mobile and tablet layouts, breakpoints, and previews require an explicit user request.
- Apply the desktop scope when using Impeccable or any other frontend design skill. Use the existing desktop screens and Gateway design system as the reference, and capture verification screenshots at desktop widths.
- For uploaded file previews across accounts, use `<x-ui.file-preview-dialog>` (`uploadedFilePreviewDialog`) from the DND Dealer Documents Final Business Plan. Follow the [uploaded file preview standard](DESIGN.md#uploaded-file-preview).
- For list filters across accounts, use the Sales Support LTO Renewal filter bar. Follow the [list filter standard](DESIGN.md#list-filters).
- For edit, save, import, and PDF export buttons, follow the [record and file action standard](DESIGN.md#record-and-file-actions).
- For compliance checklists, follow the [Permits checklist standard](DESIGN.md#compliance-checklist).
- For dashboards and summary cards, follow the [Permits & Licenses dashboard standard](DESIGN.md#dashboards-and-summary-cards).
- For workflow and deadline statuses, reuse the [existing status badge standard](DESIGN.md#status-badges).
- For transient feedback, follow the [DND toast design and behavior](DESIGN.md#toast-notifications).
- For document uploads, use the [full-row Secretary Certificate or small Building Permit field](DESIGN.md#document-upload-fields), depending on the layout.

## Implementation Rules

- Enforce authentication, account-status checks, role authorization, and validation server-side.
- Keep new compliance modules behind feature gates in `config/compliance.php` until domain business rules are approved.
- Preserve organization master data isolation, CSRF protections, session revocation on password changes, and auditability.
- Keep pages simple, uncluttered, and built with `<x-ui.*>` and `<x-icons.*>` components.
- Never run destructive database commands against unidentified or shared databases; keep PHPUnit tests on in-memory SQLite (`phpunit.xml`).

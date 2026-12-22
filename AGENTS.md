# GW-CMS Agent Guide

Laravel 12, Blade, Alpine.js and Gateway UI for compliance workflows.

## Reference Documents

- [Architecture](docs/agent/architecture.md) for module paths, workflows and tests.
- [Business rules](docs/agent/business-rules.md) and [specs](docs/specs/) define approved behavior.
- [Environment](docs/agent/environment.md) covers XAMPP, Vite and test commands.
- [Gateway design](DESIGN.md#components) for shared UI patterns.
- [Token-saving workflow](docs/agent/token-saving.md) for Graphify lookups, skill loading, and short replies.
- Engineering workflow skills from [addyosmani/agent-skills](https://github.com/addyosmani/agent-skills) live in `.agents/skills/`. Restore them with `npx skills install`.

## Agent skills

- This host discovers skills from their descriptions. Load only the skill that matches the current task. Do not load the whole pack.
- Do not load `using-agent-skills` at session start. Use it only when skill routing is unclear.
- GW-CMS `AGENTS.md`, [specs](docs/specs/), and [business rules](docs/agent/business-rules.md) take precedence over generic skill defaults. Keep using `docs/specs/_template.md` for new workflows.
- This is an established codebase. Write characterization tests before changing untested existing behavior. New features still follow the existing failing-test workflow above.

## Workflow

- Check Git status first. Preserve unrelated changes and untracked files. Read `AGENTS.md` from root to target directory. Nearer guides take precedence.
- **Default to Graphify for codebase discovery** (see [Token-saving workflow](docs/agent/token-saving.md) and `gw-cms-token-workflow`): before reading whole files or running broad searches, run `storage/app/private/codex-tools/graphify/bin/graphify.exe` (`def`, `callers`, `callees`, `tests`, `outline`) with `GRAPHIFY_BACKEND=none` and `GRAPHIFY_QUERY_LOG_DISABLE=1`, or `tools/graphify-callers.ps1`, then read only the cited line ranges. Never read `graphify-out/graph.json`, `graph.html`, or `GRAPH_REPORT.md` into context. Use `php tools/workflow-map.php` for routes/roles, exact label search for UI fields, targeted search for Laravel `app(...)` calls Graphify misses, and refresh a stale index with `graphify update .` (`GRAPHIFY_BACKEND=none`).
- Search the workspace for the exact screen label. Trace `routes/web.php` or `routes/auth.php` through middleware, handlers, services, records and tests. Check `routes/console.php` for schedules. Trace both sides of handoffs.
- Check approval and flag discrepancies with source and tests. For functional work, define acceptance criteria first. Use the [template](docs/specs/_template.md) for new workflows. Write failing tests for behavior, validation, access denial and handoffs. Make them pass, then refactor.

## Desktop UI

- Design, build and verify at desktop widths. Mobile and tablet work requires an explicit request.
- Keep screens uncluttered. Reuse `<x-ui.*>` and `<x-icons.*>`. Follow Gateway patterns for actions, badges and toasts. Use LTO Renewal filters, the Permits dashboard and checklist, the Business Plan file preview, and Secretary Certificate or Building Permit upload fields.
- Use [Frontend Prototype Mode](docs/agent/frontend-prototype-mode.md) with isolated mock data. Apply the functional workflow to production and backend integration.

## Implementation Rules

- Check `User::ROLES` in `app/Models/User.php`. Enforce authentication, active accounts, required password changes, role and record scope, and validation server-side.
- Limit account creation to admins and bootstrap seeders. Preserve CSRF, password-change session revocation, organization master data isolation and auditability. Gate new modules in `config/compliance.php` pending approval.
- Follow [verification tiers](docs/specs/_template.md#11-verification-checklist). Run focused tests then relevant regressions. Use in-memory SQLite for PHPUnit, `node --test` for affected `tests/js/`, Pint for PHP and `npm run build` for changed frontend assets.
- Verify database changes on isolated MariaDB. Never run destructive commands on unidentified or shared databases.
- Exercise affected roles, interactions and validation in a desktop browser and capture screenshots. Review the diff and report results, gaps and risks.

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
- Use the [architecture lookup guide](docs/agent/architecture.md#workflow-map) and [Token-saving workflow](docs/agent/token-saving.md) to keep discovery focused. Default to scoped compact `rg` (`rg -nH --only-matching --replace ''`) for symbol/caller lookups, `php tools/workflow-map.php` for routes and role gates, and exact label search for UI fields, then read only the cited line ranges. Graphify (`storage/app/private/codex-tools/graphify/bin/graphify.exe` with `GRAPHIFY_BACKEND=none`) is optional for multi-hop (`depth >= 2`) impact tracing or high-fan-in PHP symbols; always verify Laravel `app(...)` callers with `rg`.
- Search the workspace for the exact screen label. Trace `routes/web.php` or `routes/auth.php` through middleware, handlers, services, records and tests. Check `routes/console.php` for schedules. Trace both sides of handoffs.
- Check approval and flag discrepancies with source and tests. For functional work, define acceptance criteria first. Use the [template](docs/specs/_template.md) for new workflows. Write failing tests for behavior, validation, access denial and handoffs. Make them pass, then refactor.

## Desktop UI

- Design, build and verify at desktop widths. Mobile and tablet work requires an explicit request.
- Keep screens uncluttered. Reuse `<x-ui.*>` and `<x-icons.*>`. Follow Gateway patterns for actions, badges and toasts. Use LTO Renewal filters, the Permits dashboard and checklist, the Business Plan file preview, and Secretary Certificate or Building Permit upload fields.
- Use [Frontend Prototype Mode](docs/agent/frontend-prototype-mode.md) with isolated mock data. Apply the functional workflow to production and backend integration.

## Implementation Rules

- Check `User::ROLES` in `app/Models/User.php`. Enforce authentication, active accounts, required password changes, role and record scope, and validation server-side.
- Limit account creation to admins and bootstrap seeders. Preserve CSRF, password-change session revocation, organization master data isolation and auditability. Gate new modules in `config/compliance.php` pending approval.
- Follow [verification tiers](docs/specs/_template.md#11-verification-checklist). Run focused tests then relevant regressions. Use in-memory SQLite for PHPUnit, `node --test` for affected `tests/js/`, Pint for PHP and `npm run build` for changed frontend assets. Use native quiet flags (`--compact --no-ansi`, `pint --test`, `node --test --test-reporter=dot`, `vite build --logLevel warn`) for focused checks, or `tools/quiet-run.ps1` for large suites (50+ tests), keeping full failures visible.
- Verify database changes on isolated MariaDB. Never run destructive commands on unidentified or shared databases.
- Exercise affected roles, interactions and validation in a desktop browser and capture screenshots. Review the diff and report results, gaps and risks.
- Simplicity ladder before writing code: skip unneeded work, reuse existing repo helpers and `<x-ui.*>` components, prefer PHP/Laravel built-ins and native HTML, use installed packages, and write the minimal change. Keep validation, security, error handling, and accessibility intact.
- Browser support: target modern desktop and tablet browsers (latest Chrome, Edge, Firefox, Safari) with lightweight CSS/JS fallback only when `<= 20` lines and no new packages.

## Output Style (Caveman)

- Default to terse caveman replies to cut output tokens; switch off when user says `normal mode` or `stop caveman`.
- Answer first, then reason, then next step. Drop greetings, hedging, recaps, closers, and filler.
- Keep sentences short and clear (one idea per sentence). Never drop `not`/`never`/`no`/`only`, or alter code, commands, paths, numbers, or error strings.
- Use normal full prose for security warnings, irreversible confirmations, complex ordered steps, user questions, and anything written outside chat (code, comments, commits, docs, PRs).

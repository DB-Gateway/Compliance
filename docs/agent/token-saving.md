# Token-saving workflow

Default to scoped compact `rg`, `php tools/workflow-map.php`, and targeted line-range reads. Load skills only when they apply, and keep replies short. Use Graphify optionally for multi-hop impact tracing or high-fan-in PHP symbols.

## What each piece does

| Piece | Saves | Cost if misused |
| --- | --- | --- |
| Compact `rg` (`file:line` only) + `workflow-map.php` | ~70% less output than full-line `rg`, ~40 ms latency, 100% accurate (catches `app(...)` calls, Blade, routes) | Broad unscoped searches or reading whole files |
| Native quiet flags (focused checks) | ~85–99% less output than verbose `test`, `js`, and `build`; shorter command and ~300 ms faster than `quiet-run.ps1` | Dot output grows on 50+ test suites; Pint `-q` hides failure JSON |
| Quiet command runner (`tools/quiet-run.ps1`) | 1-line summary on pass for large suites (50+ PHP/JS tests) and exit-code-only checks; full raw output preserved on failure (Pint omits `-q` so JSON stays visible) | Extra `powershell` startup; hides stdout on inspection commands like `git diff --stat` |
| Graphify `def`, `callers`, `tests`, `outline` (optional) | Multi-hop (`depth >= 2`) impact tracing and high-fan-in PHP symbols | Misses Laravel `app(...)` calls and requires `graphify update .` when stale |
| Agent skills | Input tokens, because a skill body loads only when the task needs it | A broad skill description can load a large skill on every coding question |
| Caveman reply rules | Output tokens, by cutting filler | Always-on rules add a small input cost every session |

## Daily use

1. Start a new chat after installing or changing skills.
2. Ask the coding question directly. The agent defaults to compact `rg`, `php tools/workflow-map.php`, and reading only the cited line ranges.
3. Say `/graphify` when you want multi-hop impact analysis, or to build/refresh/query the graph by name.
4. Say `normal mode` when you want a full report. Say `caveman mode` to turn the short replies back on.

## Commands

Default lookups:

```powershell
# Compact file:line caller lookup (catches ->, ::, and app(...) calls)
rg --no-config --color never --no-heading --path-separator / -nH --only-matching --replace '' -g '*.php' -e '(?:->|::)resolveFileId\s*\(' app routes tests

# Routes and role gates
php tools/workflow-map.php lto-renewal sales_support
```

Optional Graphify commands (for multi-hop `depth >= 2` or high-fan-in PHP symbols):

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
$env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
& $graphify callers DealerDevelopmentPersistence.resolveFileId
& $graphify update .
```

PowerShell 7 is optional. Windows PowerShell can run `tools/graphify-callers.ps1`.

Quiet verification checks (prefer native quiet flags for focused runs; drop `-q` on Pint so failures keep file/fixer JSON):

```powershell
# Focused checks (shortest tokens, fastest startup)
php artisan test --compact --no-ansi tests/Unit/Dnd/ComplianceReportAggregatorTest.php
php vendor/bin/pint --test --dirty
php vendor/bin/pint --test app/Models/User.php
node --test --test-reporter=dot tests/js/dnd-reports.test.mjs
npx.cmd vite build --logLevel warn
```

Use `tools/quiet-run.ps1` for large suites (50+ PHP/JS tests, where dot output grows) or exit-code-only checks whose stdout is unneeded on pass (full raw output + exit code on failure, zero telemetry):

```powershell
powershell -NoProfile -File .\tools\quiet-run.ps1 test
powershell -NoProfile -File .\tools\quiet-run.ps1 js
powershell -NoProfile -File .\tools\quiet-run.ps1 pint
powershell -NoProfile -File .\tools\quiet-run.ps1 build
powershell -NoProfile -File .\tools\quiet-run.ps1 run git diff --check
```

Do not wrap inspection commands like `git diff --stat` in `quiet-run.ps1 run`, because it hides the output on exit 0. If `rg` is not on `PATH` in Windows PowerShell, fall back to `Select-String`.

## Installed locations

- Graphify CLI: `storage/app/private/codex-tools/graphify/bin/graphify.exe` (already present, version 0.9.130)
- Graph: `graphify-out/` (gitignored)
- Graphify skill: `.agents/skills/graphify/` in this repo, plus the user copies under `~/.agents/skills` and `~/.codex/skills`
- Workflow skill: `.agents/skills/gw-cms-token-workflow/`
- Engineering workflow skills: `.agents/skills/` from `addyosmani/agent-skills`, tracked in `skills-lock.json`
- Caveman skills: `~/.agents/skills` and `~/.grok/skills`
- Caveman always-on rules: `AGENTS.md` (GW-CMS workspace) and `~/.grok/AGENTS.md`
- Modern Web Guidance skill (`.agents/skills/modern-web-guidance/`, not auto-routed in `route-skills.php`): run `npx.cmd -y modern-web-guidance@latest search "<query>"` and `retrieve <id>` when editing HTML/CSS/client JS

Restore the engineering skills with `npx skills install`. Update them with `npx skills update -p`. Start a new chat after installing or changing skills.

Uninstall Caveman with `npx -y github:JuliusBrussee/caveman -- --uninstall`.

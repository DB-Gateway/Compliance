# Token-saving workflow

Default to scoped compact `rg`, `php tools/workflow-map.php`, and targeted line-range reads. Load skills only when they apply, and keep replies short. Use Graphify optionally for multi-hop impact tracing or high-fan-in PHP symbols.

## What each piece does

| Piece | Saves | Cost if misused |
| --- | --- | --- |
| Compact `rg` (`file:line` only) + `workflow-map.php` | ~70% less output than full-line `rg`, ~40 ms latency, 100% accurate (catches `app(...)` calls, Blade, routes) | Broad unscoped searches or reading whole files |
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

## Installed locations

- Graphify CLI: `storage/app/private/codex-tools/graphify/bin/graphify.exe` (already present, version 0.9.130)
- Graph: `graphify-out/` (gitignored)
- Graphify skill: `.agents/skills/graphify/` in this repo, plus the user copies under `~/.agents/skills` and `~/.codex/skills`
- Workflow skill: `.agents/skills/gw-cms-token-workflow/`
- Engineering workflow skills: `.agents/skills/` from `addyosmani/agent-skills`, tracked in `skills-lock.json`
- Caveman skills: `~/.agents/skills` and `~/.grok/skills`
- Caveman always-on rules: `AGENTS.md` (GW-CMS workspace) and `~/.grok/AGENTS.md`

Restore the engineering skills with `npx skills install`. Update them with `npx skills update -p`. Start a new chat after installing or changing skills.

Uninstall Caveman with `npx -y github:JuliusBrussee/caveman -- --uninstall`.
